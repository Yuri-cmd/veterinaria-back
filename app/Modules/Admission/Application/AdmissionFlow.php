<?php

namespace App\Modules\Admission\Application;

use App\Core\Http\ApiProblem;
use App\Core\Reasons\ReasonCategory;
use App\Core\Reasons\ReasonCodes;
use App\Core\Sequences\Sequences;
use App\Core\States\StateMachine;
use App\Core\Tenancy\TenantContext;
use App\Modules\Admission\Domain\AdmissionPriority;
use App\Modules\Admission\Domain\AdmissionStatus;
use App\Modules\Admission\Domain\Destination;
use App\Modules\Admission\Models\Admission;
use App\Modules\Admission\Models\PriorityChange;
use App\Modules\Admission\Models\TriageAssessment;
use App\Modules\Admission\Models\VitalSign;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientOwner;
use App\Modules\Patients\Models\PatientWeight;
use App\Modules\Scheduling\Application\ClinicTime;
use App\Modules\Scheduling\Domain\AppointmentStatus;
use App\Modules\Scheduling\Models\Appointment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Casos de uso de la admisión: llegada, triaje, prioridad, destino y cambios de estado. */
final class AdmissionFlow
{
    public function __construct(
        private readonly Sequences $sequences,
        private readonly StateMachine $states,
        private readonly ReasonCodes $reasons,
        private readonly ClinicTime $clock,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * Registra la llegada: desde una cita del mismo día o sin cita. El paciente no puede tener otra admisión abierta.
     *
     * @param  array<string, mixed>  $data
     */
    public function arrive(array $data): Admission
    {
        return DB::transaction(function () use ($data): Admission {
            $appointment = null;
            if (! empty($data['appointment_id'])) {
                $appointment = Appointment::query()->whereKey((string) $data['appointment_id'])->lockForUpdate()->first()
                    ?? throw ValidationException::withMessages(['appointment_id' => ['No encontramos esa cita.']]);
                if (! in_array($appointment->status, [AppointmentStatus::Requested, AppointmentStatus::Pending, AppointmentStatus::Confirmed], true)) {
                    throw new ApiProblem(409, 'Esa cita ya no se puede recibir: está «'.mb_strtolower($appointment->status->label()).'».', 'appointment_not_receivable');
                }
                if ($this->clock->local($appointment->starts_at)->toDateString() !== $this->clock->today()->toDateString()) {
                    throw ValidationException::withMessages(['appointment_id' => ['La cita es de otro día. Reprográmala o registra la llegada sin cita.']]);
                }
                $data['patient_id'] = $appointment->patient_id;
                $data['client_id'] = $appointment->client_id;
                $data['service_id'] = $appointment->service_id;
                $data['staff_id'] = $appointment->staff_id;
                $data['visit_reason'] = $data['visit_reason'] ?? $appointment->visit_reason;
            }

            $patient = Patient::query()->whereKey((string) ($data['patient_id'] ?? ''))->lockForUpdate()->first()
                ?? throw ValidationException::withMessages(['patient_id' => ['No encontramos a ese paciente.']]);
            if ($patient->isDeceased()) {
                throw new ApiProblem(409, 'El paciente está registrado como fallecido: no se admite.', 'patient_deceased');
            }
            if ($patient->status !== Patient::STATUS_ACTIVE) {
                throw new ApiProblem(409, 'El paciente está inactivo: reactívalo antes de admitirlo.', 'patient_inactive');
            }
            if (Admission::query()->where('patient_id', $patient->id)->whereIn('status', AdmissionStatus::active())->exists()) {
                throw new ApiProblem(409, 'Este paciente ya tiene una admisión abierta.', 'already_admitted');
            }

            $priority = AdmissionPriority::from((string) ($data['priority'] ?? ($appointment === null ? 'priority' : 'scheduled')));
            $branchId = $this->tenant->branchId() ?? throw new ApiProblem(422, 'Elige una sede.', 'branch_required');

            $admission = new Admission([
                'code' => $this->sequences->next('admission', $branchId, true)->formatted('ADM'),
                'patient_id' => $patient->id,
                'client_id' => $patient->is_provisional && ! PatientOwner::query()->where('patient_id', $patient->id)->exists() ? null : $this->clientFor($patient, $data['client_id'] ?? null),
                'appointment_id' => $appointment?->id,
                'service_id' => $data['service_id'] ?? null,
                'staff_id' => $data['staff_id'] ?? null,
                'status' => AdmissionStatus::Waiting,
                'priority' => $priority,
                'visit_reason' => isset($data['visit_reason']) && trim((string) $data['visit_reason']) !== '' ? trim((string) $data['visit_reason']) : null,
                'arrived_at' => CarbonImmutable::now(),
                'received_by' => Auth::id(),
            ]);
            $admission->branch_id = $branchId;
            $admission->save();
            $this->recordPriority($admission, null, $priority, $appointment === null ? 'Llegada sin cita' : 'Llegada con cita');

            if ($appointment !== null) {
                if ($appointment->status !== AppointmentStatus::Confirmed) {
                    $this->states->transition($appointment, 'status', AppointmentStatus::Confirmed, 'Confirmada al llegar', $appointment->lock_version);
                    $appointment->refresh();
                }
                $this->states->transition($appointment, 'status', AppointmentStatus::Waiting, 'Llegada registrada: '.$admission->code, $appointment->lock_version);
            }

            return $admission->refresh();
        });
    }

    /**
     * Hoja de triaje, con signos vitales y prioridad opcionales. Deja la admisión esperando atención.
     *
     * @param  array<string, mixed>  $data
     */
    public function triage(Admission $admission, array $data): Admission
    {
        $this->assertOpen($admission);

        return DB::transaction(function () use ($admission, $data): Admission {
            TriageAssessment::query()->create([
                'admission_id' => $admission->id,
                'consciousness' => $data['consciousness'] ?? null, 'hydration' => $data['hydration'] ?? null,
                'mucous' => $data['mucous'] ?? null, 'capillary_refill' => $data['capillary_refill'] ?? null,
                'pain' => $data['pain'] ?? null, 'mobility' => $data['mobility'] ?? null, 'breathing' => $data['breathing'] ?? null,
                'flags' => array_values($data['flags'] ?? []),
                'observation' => isset($data['observation']) && trim((string) $data['observation']) !== '' ? trim((string) $data['observation']) : null,
                'assessed_by' => Auth::id(), 'assessed_at' => CarbonImmutable::now(),
            ]);
            if (is_array($data['vitals'] ?? null) && array_filter($data['vitals'], fn (mixed $value): bool => $value !== null && $value !== '') !== []) {
                $this->recordVitals($admission, $data['vitals']);
            }
            if (! empty($data['priority']) && $data['priority'] !== $admission->priority->value) {
                $this->changePriority($admission, AdmissionPriority::from((string) $data['priority']), $data['priority_note'] ?? 'Triaje');
            }
            if (in_array($admission->status, [AdmissionStatus::Waiting, AdmissionStatus::InTriage], true)) {
                $this->states->transition($admission, 'status', AdmissionStatus::WaitingCare, 'Triaje realizado', $admission->lock_version);
            }

            return $admission->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $vitals
     */
    public function recordVitals(Admission $admission, array $vitals): VitalSign
    {
        $this->assertOpen($admission);
        $now = CarbonImmutable::now();
        $sign = VitalSign::query()->create([
            'patient_id' => $admission->patient_id, 'admission_id' => $admission->id, 'measured_at' => $now, 'measured_by' => Auth::id(),
            'weight_kg' => $vitals['weight_kg'] ?? null, 'temperature_c' => $vitals['temperature_c'] ?? null,
            'heart_rate' => $vitals['heart_rate'] ?? null, 'respiratory_rate' => $vitals['respiratory_rate'] ?? null,
            'bp_systolic' => $vitals['bp_systolic'] ?? null, 'bp_diastolic' => $vitals['bp_diastolic'] ?? null,
            'spo2' => $vitals['spo2'] ?? null,
            'note' => isset($vitals['note']) && trim((string) $vitals['note']) !== '' ? trim((string) $vitals['note']) : null,
        ]);
        // El peso medido también queda en la curva de peso del paciente.
        if (($vitals['weight_kg'] ?? null) !== null && $vitals['weight_kg'] !== '') {
            PatientWeight::query()->create(['patient_id' => $admission->patient_id, 'weight_kg' => $vitals['weight_kg'], 'measured_at' => $now, 'recorded_by' => Auth::id(), 'note' => 'Admisión '.$admission->code]);
        }

        return $sign;
    }

    public function changePriority(Admission $admission, AdmissionPriority $to, ?string $note): Admission
    {
        $this->assertOpen($admission);
        if ($admission->priority === $to) {
            return $admission;
        }
        $from = $admission->priority;
        $admission->priority = $to;
        $admission->save();
        $this->recordPriority($admission, $from, $to, $note);

        return $admission;
    }

    public function decideDestination(Admission $admission, Destination $destination, ?string $note): Admission
    {
        $this->assertOpen($admission);
        $admission->destination = $destination;
        $admission->destination_note = $note !== null && trim($note) !== '' ? trim($note) : null;
        $admission->destination_by = Auth::id();
        $admission->destination_at = CarbonImmutable::now();
        $admission->save();
        if ($destination !== Destination::Wait && in_array($admission->status, [AdmissionStatus::Waiting, AdmissionStatus::InTriage], true)) {
            $this->states->transition($admission, 'status', AdmissionStatus::WaitingCare, 'Destino: '.$destination->label(), $admission->lock_version);
        }

        return $admission->refresh();
    }

    /**
     * Cambio de estado de la admisión; arrastra a la cita de origen (en atención / atendida).
     *
     * @param  array<string, mixed>  $data
     */
    public function transition(Admission $admission, AdmissionStatus $to, array $data, int $lockVersion): Admission
    {
        return DB::transaction(function () use ($admission, $to, $data, $lockVersion): Admission {
            $reason = null;
            if ($to === AdmissionStatus::Cancelled) {
                $code = $this->reasons->resolve(ReasonCategory::ADMISSION_CANCELLATION, (string) ($data['reason_code'] ?? ''), $data['reason_note'] ?? null);
                $note = trim((string) ($data['reason_note'] ?? ''));
                $reason = trim($code->label.($note !== '' ? ': '.$note : ''));
                $admission->status_reason = $reason;
            }
            if ($to === AdmissionStatus::Done && $admission->status === AdmissionStatus::WaitingCare && ! ($admission->destination?->endsAdmission() ?? false)) {
                throw new ApiProblem(409, 'Para finalizar sin atender, el destino debe ser hospitalización o derivación.', 'destination_required');
            }
            if ($to === AdmissionStatus::InCare) {
                $admission->care_started_at = CarbonImmutable::now();
                if ($admission->destination === null) {
                    $admission->destination = Destination::Consult;
                    $admission->destination_by = Auth::id();
                    $admission->destination_at = CarbonImmutable::now();
                }
            }
            if ($to->isFinal()) {
                $admission->ended_at = CarbonImmutable::now();
            }
            $this->states->transition($admission, 'status', $to, $reason, $lockVersion);

            if ($admission->appointment_id !== null && in_array($to, [AdmissionStatus::InCare, AdmissionStatus::Done], true)) {
                $appointment = Appointment::query()->whereKey($admission->appointment_id)->lockForUpdate()->first();
                $next = $to === AdmissionStatus::InCare ? AppointmentStatus::InService : AppointmentStatus::Done;
                if ($appointment !== null && in_array($next, $appointment->status->allowedTransitions(), true)) {
                    $this->states->transition($appointment, 'status', $next, 'Admisión '.$admission->code, $appointment->lock_version);
                }
            }

            return $admission->refresh();
        });
    }

    private function assertOpen(Admission $admission): void
    {
        if ($admission->status->isFinal()) {
            throw new ApiProblem(409, 'La admisión ya está cerrada.', 'admission_closed');
        }
    }

    private function recordPriority(Admission $admission, ?AdmissionPriority $from, AdmissionPriority $to, ?string $note): void
    {
        PriorityChange::query()->create([
            'admission_id' => $admission->id, 'from_priority' => $from?->value, 'to_priority' => $to->value,
            'note' => $note !== null && trim($note) !== '' ? trim($note) : null, 'changed_by' => Auth::id(),
        ]);
    }

    private function clientFor(Patient $patient, mixed $requested): string
    {
        $owners = PatientOwner::query()->where('patient_id', $patient->id)->orderByDesc('is_primary')->get();
        if (is_string($requested) && $requested !== '') {
            $owner = $owners->firstWhere('client_id', $requested);
            if (! $owner instanceof PatientOwner) {
                throw ValidationException::withMessages(['client_id' => ['Ese cliente no es titular del paciente.']]);
            }

            return $owner->client_id;
        }
        $first = $owners->first();
        if (! $first instanceof PatientOwner) {
            throw ValidationException::withMessages(['patient_id' => ['El paciente no tiene titular registrado.']]);
        }

        return $first->client_id;
    }
}
