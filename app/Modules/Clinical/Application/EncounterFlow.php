<?php

namespace App\Modules\Clinical\Application;

use App\Core\Http\ApiProblem;
use App\Core\Sequences\Sequences;
use App\Core\States\StateMachine;
use App\Core\Tenancy\TenantContext;
use App\Modules\Admission\Application\AdmissionFlow;
use App\Modules\Admission\Domain\AdmissionStatus;
use App\Modules\Admission\Models\Admission;
use App\Modules\Admission\Models\VitalSign;
use App\Modules\Clinical\Domain\EncounterForm;
use App\Modules\Clinical\Domain\EncounterKind;
use App\Modules\Clinical\Domain\EncounterStatus;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Clinical\Models\EncounterAddendum;
use App\Modules\Clinical\Models\EncounterExamItem;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientOwner;
use App\Modules\Patients\Models\PatientWeight;
use App\Modules\Staff\Models\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Casos de uso de la consulta: abrirla, guardar el borrador, cerrarla y corregirla con adendas. */
final class EncounterFlow
{
    /** Campos de la cabecera y la anamnesis que se guardan tal cual vienen. */
    private const TEXT_FIELDS = [
        'reason', 'reported_by', 'an_onset', 'an_evolution', 'an_symptoms', 'an_diet', 'an_water', 'an_elimination', 'an_behavior', 'an_exposure',
        'an_previous_meds', 'assessment', 'severity', 'prognosis', 'plan',
    ];

    public function __construct(
        private readonly Sequences $sequences,
        private readonly StateMachine $states,
        private readonly TenantContext $tenant,
        private readonly AdmissionFlow $admissions,
        private readonly ClosingRules $rules,
        private readonly EncounterForms $forms,
    ) {}

    /**
     * Abre la consulta desde una admisión o crea una atención no programada. Si la admisión ya tiene su consulta
     * en curso, devuelve esa misma: abrir dos veces no duplica nada.
     *
     * @param  array<string, mixed>  $data
     */
    public function open(array $data): Encounter
    {
        $staff = $this->currentStaff();

        return DB::transaction(function () use ($data, $staff): Encounter {
            $admission = null;
            if (! empty($data['admission_id'])) {
                $admission = Admission::query()->whereKey((string) $data['admission_id'])->lockForUpdate()->first()
                    ?? throw ValidationException::withMessages(['admission_id' => ['No encontramos esa admisión.']]);
                $existing = Encounter::query()->where('admission_id', $admission->id)->first();
                if ($existing instanceof Encounter) {
                    if ($existing->isClosed()) {
                        throw new ApiProblem(409, 'Esa admisión ya tiene su consulta cerrada.', 'encounter_closed');
                    }

                    return $this->fresh($existing);
                }
                if ($admission->status->isFinal()) {
                    throw new ApiProblem(409, 'La admisión ya está cerrada: no se puede abrir una consulta.', 'admission_closed');
                }
                $data['patient_id'] = $admission->patient_id;
            }

            $patient = Patient::query()->whereKey((string) ($data['patient_id'] ?? ''))->lockForUpdate()->first()
                ?? throw ValidationException::withMessages(['patient_id' => ['No encontramos a ese paciente.']]);
            if ($patient->isDeceased()) {
                throw new ApiProblem(409, 'El paciente está registrado como fallecido: no se abre una consulta.', 'patient_deceased');
            }
            if ($patient->status !== Patient::STATUS_ACTIVE) {
                throw new ApiProblem(409, 'El paciente está inactivo: reactívalo antes de atenderlo.', 'patient_inactive');
            }

            [$occurred, $recorded, $late] = $this->timing($data['occurred_at'] ?? null, $data['late_reason'] ?? null);
            $branchId = $this->tenant->branchId() ?? throw new ApiProblem(422, 'Elige una sede.', 'branch_required');

            $encounter = new Encounter([
                'code' => $this->sequences->next('encounter', $branchId, true)->formatted('CON'),
                'patient_id' => $patient->id,
                'client_id' => $admission->client_id ?? PatientOwner::query()->where('patient_id', $patient->id)->orderByDesc('is_primary')->value('client_id'),
                'admission_id' => $admission?->id,
                'appointment_id' => $admission?->appointment_id,
                'staff_id' => $staff->id,
                'kind' => EncounterKind::from((string) ($data['kind'] ?? 'general')),
                'status' => EncounterStatus::Draft,
                'occurred_at' => $occurred,
                'recorded_at' => $recorded,
                'is_late' => $late !== null,
                'late_reason' => $late,
                'reason' => $this->clean($data['reason'] ?? $admission?->visit_reason),
                'created_by' => Auth::id(),
            ]);
            $encounter->branch_id = $branchId;
            $encounter->save();

            foreach (EncounterForm::allItems() as $slot) {
                EncounterExamItem::query()->create($slot + ['encounter_id' => $encounter->id, 'status' => EncounterForm::NOT_EVALUATED, 'source' => 'observed']);
            }

            if ($admission !== null && in_array($admission->status, [AdmissionStatus::Waiting, AdmissionStatus::InTriage, AdmissionStatus::WaitingCare], true)) {
                $this->admissions->transition($admission, AdmissionStatus::InCare, [], $admission->lock_version);
            }

            return $this->fresh($encounter);
        });
    }

    /**
     * Guarda el borrador (también el autoguardado). Lo que otra persona guardó primero se rechaza con 409.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(Encounter $encounter, array $data, int $lockVersion, bool $canWriteRestricted): Encounter
    {
        return DB::transaction(function () use ($encounter, $data, $lockVersion, $canWriteRestricted): Encounter {
            $this->assertDraft($encounter);

            $changed = [];
            foreach (self::TEXT_FIELDS as $field) {
                if (array_key_exists($field, $data)) {
                    $next = $this->clean($data[$field]);
                    if ($next !== $encounter->getAttribute($field)) {
                        $changed[] = $field;
                    }
                    $encounter->setAttribute($field, $next);
                }
            }
            // Lo que alguien cambió ya no es «copiado».
            if ($encounter->copied_fields !== null) {
                $encounter->copied_fields = array_values(array_diff($encounter->copied_fields, $changed)) ?: null;
            }
            if ($canWriteRestricted && array_key_exists('restricted_note', $data)) {
                $encounter->restricted_note = $this->clean($data['restricted_note']);
            }
            if (array_key_exists('kind', $data) && $data['kind'] !== null) {
                $encounter->kind = EncounterKind::from((string) $data['kind']);
            }
            if (array_key_exists('occurred_at', $data) || array_key_exists('late_reason', $data)) {
                [$occurred, , $late] = $this->timing($data['occurred_at'] ?? $encounter->occurred_at->toIso8601String(), $data['late_reason'] ?? $encounter->late_reason, $encounter->recorded_at);
                $encounter->occurred_at = $occurred;
                $encounter->is_late = $late !== null;
                $encounter->late_reason = $late;
            }
            // Aunque solo cambie el examen, la versión debe avanzar para que otra persona vea el conflicto.
            $encounter->forceFill(['lock_version' => $lockVersion + 1])->saveWithVersion($lockVersion, $data);

            foreach ((array) ($data['exam'] ?? []) as $key => $entry) {
                $this->saveExamItem($encounter, (string) $key, (array) $entry);
            }
            $this->forms->save($encounter, (array) ($data['fields'] ?? []));

            return $this->fresh($encounter);
        });
    }

    /**
     * Trae de la última consulta cerrada del paciente la anamnesis, la evaluación y el plan, solo a los campos vacíos, y
     * los deja señalados como copiados (R18). El examen, los diagnósticos, los signos y la nota restringida no se copian.
     */
    public function copyPrevious(Encounter $encounter, int $lockVersion): Encounter
    {
        return DB::transaction(function () use ($encounter, $lockVersion): Encounter {
            $this->assertDraft($encounter);
            $previous = Encounter::query()->where('patient_id', $encounter->patient_id)->whereKeyNot($encounter->id)
                ->where('status', EncounterStatus::Closed->value)->orderByDesc('occurred_at')->first();
            if ($previous === null) {
                throw new ApiProblem(422, 'Este paciente no tiene una consulta anterior cerrada.', 'no_previous_encounter');
            }

            $copied = [];
            foreach ([...array_keys(EncounterForm::ANAMNESIS), 'assessment', 'plan'] as $field) {
                if ($encounter->getAttribute($field) === null && $previous->getAttribute($field) !== null) {
                    $encounter->setAttribute($field, $previous->getAttribute($field));
                    $copied[] = $field;
                }
            }
            if ($copied === []) {
                throw new ApiProblem(422, 'No hay nada que copiar: los campos ya están escritos o la consulta anterior los dejó vacíos.', 'nothing_to_copy');
            }
            $encounter->copied_from_id = $previous->id;
            $encounter->copied_fields = array_values(array_unique([...($encounter->copied_fields ?? []), ...$copied]));
            $encounter->forceFill(['lock_version' => $lockVersion + 1])->saveWithVersion($lockVersion);

            return $this->fresh($encounter);
        });
    }

    /**
     * Marca todos los ítems aún sin evaluar como normales. Es un gesto explícito, nunca el valor por defecto (R18).
     */
    public function markAllNormal(Encounter $encounter, int $lockVersion): Encounter
    {
        return DB::transaction(function () use ($encounter, $lockVersion): Encounter {
            $this->assertDraft($encounter);
            $encounter->forceFill(['lock_version' => $lockVersion + 1])->saveWithVersion($lockVersion);
            EncounterExamItem::query()->where('encounter_id', $encounter->id)->where('status', EncounterForm::NOT_EVALUATED)
                ->get()->each(fn (EncounterExamItem $item) => $item->update(['status' => EncounterForm::NORMAL, 'source' => 'observed']));

            return $this->fresh($encounter);
        });
    }

    /**
     * Cierra la consulta si está completa. Cerrada, ya no se edita: solo admite adendas.
     */
    public function close(Encounter $encounter, string $summary, int $lockVersion): Encounter
    {
        $this->currentStaff();

        return DB::transaction(function () use ($encounter, $summary, $lockVersion): Encounter {
            $this->assertDraft($encounter);
            $missing = $this->rules->missing($encounter);
            if ($missing !== []) {
                throw ValidationException::withMessages(['close' => $missing]);
            }
            $encounter->closing_summary = trim($summary);
            $encounter->closed_at = CarbonImmutable::now();
            $encounter->closed_by = Auth::id();
            $this->states->transition($encounter, 'status', EncounterStatus::Closed, 'Consulta cerrada', $lockVersion);

            return $this->fresh($encounter);
        });
    }

    /**
     * @param  array{reason: string, body: string}  $data
     */
    public function addAddendum(Encounter $encounter, array $data): EncounterAddendum
    {
        $this->currentStaff();
        if (! $encounter->isClosed()) {
            throw new ApiProblem(409, 'Solo una consulta cerrada admite adendas: esta aún se puede editar.', 'encounter_open');
        }

        return DB::transaction(function () use ($encounter, $data): EncounterAddendum {
            $addendum = new EncounterAddendum(['encounter_id' => $encounter->id, 'reason' => trim($data['reason']), 'body' => trim($data['body']), 'created_by' => Auth::id()]);
            $addendum->save();

            return $addendum->load('author');
        });
    }

    /**
     * Toma de signos vitales dentro de la consulta. Con peso, también queda en la curva de peso del paciente.
     *
     * @param  array<string, mixed>  $vitals
     */
    public function recordVitals(Encounter $encounter, array $vitals): VitalSign
    {
        $this->assertDraft($encounter);

        return DB::transaction(function () use ($encounter, $vitals): VitalSign {
            $now = CarbonImmutable::now();
            $sign = VitalSign::query()->create([
                'patient_id' => $encounter->patient_id, 'admission_id' => $encounter->admission_id, 'encounter_id' => $encounter->id,
                'measured_at' => $now, 'measured_by' => Auth::id(),
                'weight_kg' => $vitals['weight_kg'] ?? null, 'temperature_c' => $vitals['temperature_c'] ?? null,
                'heart_rate' => $vitals['heart_rate'] ?? null, 'respiratory_rate' => $vitals['respiratory_rate'] ?? null,
                'bp_systolic' => $vitals['bp_systolic'] ?? null, 'bp_diastolic' => $vitals['bp_diastolic'] ?? null,
                'spo2' => $vitals['spo2'] ?? null, 'note' => $this->clean($vitals['note'] ?? null),
            ]);
            if (($vitals['weight_kg'] ?? null) !== null && $vitals['weight_kg'] !== '') {
                PatientWeight::query()->create(['patient_id' => $encounter->patient_id, 'weight_kg' => $vitals['weight_kg'], 'measured_at' => $now, 'recorded_by' => Auth::id(), 'note' => 'Consulta '.$encounter->code]);
            }

            return $sign;
        });
    }

    /** Solo un profesional vinculado a su usuario atiende: así cada registro clínico tiene autor identificable. */
    public function currentStaff(): Staff
    {
        $staff = Staff::query()->where('user_id', Auth::id())->where('status', Staff::STATUS_ACTIVE)->first();
        if (! $staff instanceof Staff) {
            throw new ApiProblem(422, 'Tu usuario no está vinculado a una persona del personal activa. Pide a la administración que lo vincule en Administración → Equipo → Personal.', 'staff_required');
        }

        return $staff;
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function saveExamItem(Encounter $encounter, string $key, array $entry): void
    {
        [$section, $item] = array_pad(explode('.', $key, 2), 2, '');
        if (! array_key_exists($item, EncounterForm::items($section)) || ! in_array($section, [EncounterForm::SECTION_GENERAL, EncounterForm::SECTION_SYSTEM], true)) {
            throw ValidationException::withMessages(['exam' => ['Ítem de examen desconocido: '.$key.'.']]);
        }
        $row = EncounterExamItem::query()->where('encounter_id', $encounter->id)->where('section', $section)->where('item', $item)->first()
            ?? new EncounterExamItem(['encounter_id' => $encounter->id, 'section' => $section, 'item' => $item]);
        $status = (string) ($entry['status'] ?? $row->status ?? EncounterForm::NOT_EVALUATED);
        if (! array_key_exists($status, EncounterForm::STATUSES)) {
            throw ValidationException::withMessages(['exam' => ['Estado de examen no válido en '.$key.'.']]);
        }
        $row->status = $status;
        if (array_key_exists('source', $entry) && array_key_exists((string) $entry['source'], EncounterForm::SOURCES)) {
            $row->source = (string) $entry['source'];
        }
        if (array_key_exists('finding', $entry)) {
            $row->finding = $this->clean($entry['finding']);
        }
        $row->save();
    }

    /**
     * Calcula cuándo ocurrió y cuándo se registró. Si la diferencia pasa del umbral, es un registro tardío y pide motivo.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string|null}
     */
    private function timing(mixed $occurredAt, mixed $lateReason, ?CarbonImmutable $recordedAt = null): array
    {
        $recorded = $recordedAt ?? CarbonImmutable::now();
        $occurred = is_string($occurredAt) && $occurredAt !== '' ? CarbonImmutable::parse($occurredAt) : $recorded;
        if ($occurred->greaterThan($recorded->addMinutes(2))) {
            throw ValidationException::withMessages(['occurred_at' => ['La atención no puede ser en el futuro.']]);
        }
        $late = $occurred->diffInMinutes($recorded, true) > (int) config('clinical.late_after_minutes');
        if (! $late) {
            return [$occurred, $recorded, null];
        }
        $reason = $this->clean($lateReason);
        if ($reason === null) {
            throw ValidationException::withMessages(['late_reason' => ['Esta atención ocurrió hace tiempo: explica por qué se registra ahora.']]);
        }

        return [$occurred, $recorded, $reason];
    }

    private function assertDraft(Encounter $encounter): void
    {
        if ($encounter->isClosed()) {
            throw new ApiProblem(409, 'La consulta ya está cerrada: usa una adenda para corregirla.', 'encounter_closed');
        }
    }

    private function clean(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function fresh(Encounter $encounter): Encounter
    {
        return $encounter->refresh()->load(Encounter::DETAIL_RELATIONS);
    }
}
