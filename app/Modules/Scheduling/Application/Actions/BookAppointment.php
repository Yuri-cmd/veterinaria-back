<?php

namespace App\Modules\Scheduling\Application\Actions;

use App\Core\Http\ApiProblem;
use App\Core\Reasons\ReasonCategory;
use App\Core\Reasons\ReasonCodes;
use App\Core\Sequences\Sequences;
use App\Core\States\StateMachine;
use App\Core\Tenancy\TenantContext;
use App\Modules\Organization\Application\BranchCalendar;
use App\Modules\Organization\Models\Resource;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientOwner;
use App\Modules\Scheduling\Application\ClinicTime;
use App\Modules\Scheduling\Application\Conflicts;
use App\Modules\Scheduling\Application\ResourceBlocks;
use App\Modules\Scheduling\Domain\AppointmentStatus;
use App\Modules\Scheduling\Models\Appointment;
use App\Modules\Scheduling\Models\AppointmentService;
use App\Modules\Staff\Application\StaffAvailability;
use App\Modules\Staff\Models\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Crea y reprograma citas. Todo ocurre en una transacción que bloquea (FOR UPDATE) al paciente, al profesional y al
 * recurso antes de revisar el cruce de horarios, así dos recepcionistas que reservan a la vez no pueden duplicar el
 * mismo turno (C06).
 */
final class BookAppointment
{
    public function __construct(
        private readonly Sequences $sequences,
        private readonly Conflicts $conflicts,
        private readonly ClinicTime $clock,
        private readonly BranchCalendar $calendar,
        private readonly StateMachine $states,
        private readonly ReasonCodes $reasons,
        private readonly TenantContext $tenant,
        private readonly StaffAvailability $staffAvailability,
        private readonly ResourceBlocks $blocks,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?string $rescheduledFromId = null): Appointment
    {
        $branchId = $this->tenant->branchId();
        if ($branchId === null) {
            throw new ApiProblem(422, 'Elige la sede activa antes de agendar.', 'branch_required');
        }

        return DB::transaction(function () use ($data, $branchId, $rescheduledFromId): Appointment {
            $patient = $this->lockedPatient((string) $data['patient_id']);
            $service = AppointmentService::query()->whereKey((string) $data['service_id'])->where('is_active', true)->first()
                ?? throw ValidationException::withMessages(['service_id' => ['Elige un servicio activo.']]);
            $staffId = $this->lockedStaff($data['staff_id'] ?? null);
            $resourceId = $this->lockedResource($data['resource_id'] ?? null, $service, $branchId);

            $start = $this->clock->at((string) $data['date'], (string) $data['start_time']);
            $end = $start->addMinutes($service->duration_minutes);
            $until = $end->addMinutes($service->buffer_minutes);
            $channel = (string) ($data['channel'] ?? 'phone');

            $this->assertOpen($branchId, (string) $data['date'], $start, $end);
            $this->assertStaffAvailable($staffId, $branchId, (string) $data['date'], $start, $end);
            if ($channel !== 'walk_in' && $start < CarbonImmutable::now()->subMinutes(5)) {
                throw ValidationException::withMessages(['start_time' => ['Esa hora ya pasó.']]);
            }
            $this->assertFree($start, $until, $staffId, $resourceId, $patient->id, $rescheduledFromId);

            $status = match (true) {
                $channel === 'web' => AppointmentStatus::Requested,
                (bool) ($data['confirm'] ?? false) => AppointmentStatus::Confirmed,
                default => AppointmentStatus::Pending,
            };

            $appointment = new Appointment([
                'code' => $this->sequences->next('appointment', $branchId, true)->formatted('CIT'),
                'patient_id' => $patient->id,
                'client_id' => $this->clientFor($patient, $data['client_id'] ?? null),
                'service_id' => $service->id,
                'staff_id' => $staffId,
                'resource_id' => $resourceId,
                'starts_at' => $start->utc(),
                'ends_at' => $end->utc(),
                'blocks_until' => $until->utc(),
                'status' => $status,
                'visit_reason' => $this->text($data['visit_reason'] ?? null),
                'notes' => $this->text($data['notes'] ?? null),
                'priority' => (string) ($data['priority'] ?? 'normal'),
                'channel' => $channel,
                'rescheduled_from_id' => $rescheduledFromId,
                'series_id' => $data['series_id'] ?? null,
                'series_position' => $data['series_position'] ?? null,
                'series_total' => $data['series_total'] ?? null,
                'created_by' => Auth::id(),
            ]);
            $appointment->branch_id = $branchId;
            $appointment->save();

            return $appointment->refresh();
        });
    }

    /**
     * Reprograma: crea la cita nueva y deja la anterior en «Reprogramada», con su motivo, en una sola transacción.
     *
     * @param  array<string, mixed>  $data
     */
    public function reschedule(Appointment $old, array $data, int $lockVersion): Appointment
    {
        $reason = $this->reasons->resolve(ReasonCategory::APPOINTMENT_CANCELLATION, (string) ($data['reason_code'] ?? ''), $data['reason_note'] ?? null);

        return DB::transaction(function () use ($old, $data, $lockVersion, $reason): Appointment {
            if (! $old->status->blocksCalendar() || in_array($old->status, [AppointmentStatus::InService], true)) {
                throw new ApiProblem(409, 'Esta cita ya no se puede reprogramar.', 'invalid_transition');
            }
            $new = $this->create([
                'patient_id' => $old->patient_id, 'client_id' => $old->client_id, 'service_id' => $old->service_id,
                'staff_id' => $data['staff_id'] ?? $old->staff_id, 'resource_id' => $data['resource_id'] ?? $old->resource_id,
                'date' => $data['date'], 'start_time' => $data['start_time'], 'channel' => $old->channel === 'web' ? 'phone' : $old->channel,
                'visit_reason' => $old->visit_reason, 'notes' => $old->notes, 'priority' => $old->priority, 'confirm' => $old->status === AppointmentStatus::Confirmed,
                // La cita nueva sigue en la misma serie, en el mismo lugar.
                'series_id' => $old->series_id, 'series_position' => $old->series_position, 'series_total' => $old->series_total,
            ], $old->id);

            $label = trim($reason->label.(isset($data['reason_note']) && trim((string) $data['reason_note']) !== '' ? ': '.trim((string) $data['reason_note']) : ''));
            $old->status_reason = $label;
            $this->states->transition($old, 'status', AppointmentStatus::Rescheduled, $label, $lockVersion);

            return $new;
        });
    }

    private function lockedPatient(string $id): Patient
    {
        $patient = Patient::query()->whereKey($id)->lockForUpdate()->first()
            ?? throw ValidationException::withMessages(['patient_id' => ['No encontramos a ese paciente.']]);
        if ($patient->isDeceased()) {
            throw new ApiProblem(409, 'El paciente está registrado como fallecido: no se agendan citas.', 'patient_deceased');
        }
        if ($patient->status !== Patient::STATUS_ACTIVE) {
            throw new ApiProblem(409, 'El paciente está inactivo: reactívalo antes de agendar.', 'patient_inactive');
        }

        return $patient;
    }

    private function lockedStaff(mixed $id): ?string
    {
        if (! is_string($id) || $id === '') {
            return null;
        }
        $staff = Staff::query()->whereKey($id)->lockForUpdate()->first();
        if ($staff === null || ! $staff->isActive()) {
            throw ValidationException::withMessages(['staff_id' => ['Elige un profesional activo.']]);
        }

        return $staff->id;
    }

    private function lockedResource(mixed $id, AppointmentService $service, string $branchId): ?string
    {
        if (! is_string($id) || $id === '') {
            return null;
        }
        $resource = Resource::query()->whereKey($id)->where('branch_id', $branchId)->where('is_active', true)->lockForUpdate()->first()
            ?? throw ValidationException::withMessages(['resource_id' => ['Elige un recurso activo de esta sede.']]);
        if ($service->resource_type !== null && $resource->type !== $service->resource_type) {
            throw ValidationException::withMessages(['resource_id' => ["Este servicio necesita: {$service->resource_type->label()}."]]);
        }

        return $resource->id;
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

    private function assertOpen(string $branchId, string $date, CarbonImmutable $start, CarbonImmutable $end): void
    {
        $day = $this->calendar->day($branchId, CarbonImmutable::parse($date));
        if ($day['holiday'] !== null) {
            throw ValidationException::withMessages(['date' => ["La sede no atiende ese día ({$day['holiday']})."]]);
        }
        $from = $this->clock->local($start)->format('H:i');
        $to = $this->clock->local($end)->format('H:i');
        foreach ($day['ranges'] as $range) {
            if ($from >= $range['opens_at'] && $to <= $range['closes_at']) {
                return;
            }
        }

        throw ValidationException::withMessages(['start_time' => ['La sede no atiende en ese horario.']]);
    }

    private function assertStaffAvailable(?string $staffId, string $branchId, string $date, CarbonImmutable $start, CarbonImmutable $end): void
    {
        if ($staffId === null) {
            return;
        }
        $reason = $this->staffAvailability->reasonUnavailable($staffId, $branchId, $date, $this->clock->local($start)->format('H:i'), $this->clock->local($end)->format('H:i'));
        if ($reason !== null) {
            throw ValidationException::withMessages(['staff_id' => [$reason]]);
        }
    }

    private function assertFree(CarbonImmutable $start, CarbonImmutable $until, ?string $staffId, ?string $resourceId, string $patientId, ?string $exceptId): void
    {
        $blocked = $resourceId === null ? null : $this->blocks->overlapping($resourceId, $start->utc(), $until->utc())->first();
        if ($blocked !== null) {
            throw new ApiProblem(409, "El consultorio o recurso está bloqueado en ese horario: {$blocked->reason}.", 'resource_blocked', 'Recurso bloqueado');
        }
        $conflicts = $this->conflicts->find($start->utc(), $until->utc(), $staffId, $resourceId, $patientId, $exceptId);
        if ($conflicts->isEmpty()) {
            return;
        }
        $first = $conflicts->first();
        $what = ['staff' => 'El profesional ya tiene una cita en ese horario.', 'resource' => 'El consultorio o recurso ya está ocupado en ese horario.', 'patient' => 'El paciente ya tiene una cita en ese horario.'][$first['kind']];

        throw new ApiProblem(409, $what, 'appointment_conflict', 'Horario ocupado', [
            'conflicts' => $conflicts->map(fn (array $item): array => ['kind' => $item['kind'], 'code' => $item['appointment']->code, 'starts_at' => $item['appointment']->starts_at->toIso8601String()])->all(),
        ]);
    }

    private function text(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
