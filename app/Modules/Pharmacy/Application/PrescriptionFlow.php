<?php

namespace App\Modules\Pharmacy\Application;

use App\Core\Http\ApiProblem;
use App\Core\Sequences\Sequences;
use App\Core\States\StateMachine;
use App\Modules\Clinical\Application\EncounterFlow;
use App\Modules\Clinical\Domain\EncounterStatus;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientAllergy;
use App\Modules\Patients\Models\PatientWeight;
use App\Modules\Pharmacy\Domain\Dosage;
use App\Modules\Pharmacy\Domain\PrescriptionStatus;
use App\Modules\Pharmacy\Domain\Substance;
use App\Modules\Pharmacy\Models\AllergyOverride;
use App\Modules\Pharmacy\Models\ContraindicationOverride;
use App\Modules\Pharmacy\Models\Medication;
use App\Modules\Pharmacy\Models\MedicationDoseLimit;
use App\Modules\Pharmacy\Models\Prescription;
use App\Modules\Pharmacy\Models\PrescriptionItem;
use App\Modules\Staff\Models\Credential;
use App\Modules\Staff\Models\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Receta de un paciente. Un borrador se edita; al emitir se asigna el número legal, se retoma el peso y se cruza
 * contra las alergias y las contraindicaciones
 * por condición crónica (C14). Lo emitido no se edita: se modifica con una versión nueva y se anula con motivo (R8).
 */
final class PrescriptionFlow
{
    private const MAX_ITEMS = 15;

    public function __construct(
        private readonly Sequences $sequences,
        private readonly StateMachine $states,
        private readonly EncounterFlow $encounters,
        private readonly Contraindications $contraindications,
    ) {}

    /**
     * @param  array{patient_id: string, encounter_id?: string|null, instructions?: string|null, items: list<array<string, mixed>>}  $data
     */
    public function createDraft(array $data): Prescription
    {
        $staff = $this->encounters->currentStaff();
        $patient = Patient::query()->findOrFail((string) $data['patient_id']);
        $this->assertPatientOpen($patient);
        $encounter = $this->encounterOf($patient, $data['encounter_id'] ?? null);
        $items = $this->normalizedItems($data['items']);

        return DB::transaction(function () use ($data, $staff, $patient, $encounter, $items): Prescription {
            $prescription = new Prescription([
                'patient_id' => $patient->id, 'encounter_id' => $encounter?->id, 'staff_id' => $staff->id,
                'status' => PrescriptionStatus::Draft, 'version' => 1, 'instructions' => $this->clean($data['instructions'] ?? null),
                'created_by' => Auth::id(),
            ]);
            $this->snapshotWeight($prescription);
            $prescription->save();
            $this->replaceItems($prescription, $items);

            return $prescription;
        });
    }

    /**
     * @param  array{instructions?: string|null, items?: list<array<string, mixed>>}  $data
     */
    public function updateDraft(Prescription $prescription, array $data, int $lockVersion): Prescription
    {
        $this->assertDraft($prescription);
        $items = array_key_exists('items', $data) ? $this->normalizedItems($data['items']) : null;

        return DB::transaction(function () use ($prescription, $data, $items, $lockVersion): Prescription {
            if (array_key_exists('instructions', $data)) {
                $prescription->instructions = $this->clean($data['instructions']);
            }
            $this->snapshotWeight($prescription);
            $prescription->forceFill(['lock_version' => $lockVersion + 1])->saveWithVersion($lockVersion, $data);
            if ($items !== null) {
                $this->replaceItems($prescription, $items);
            }

            return $prescription;
        });
    }

    public function discardDraft(Prescription $prescription): void
    {
        $this->assertDraft($prescription);
        DB::transaction(function () use ($prescription): void {
            PrescriptionItem::query()->where('prescription_id', $prescription->id)->delete();
            $prescription->delete();
        });
    }

    /**
     * @param  list<array{medication_id: string, reason: string}>  $overrides
     */
    public function issue(Prescription $prescription, array $overrides, int $lockVersion): Prescription
    {
        $this->assertDraft($prescription);
        $staff = $this->encounters->currentStaff();
        $this->assertCredential($staff);

        return DB::transaction(function () use ($prescription, $overrides, $lockVersion, $staff): Prescription {
            $prescription = Prescription::query()->whereKey($prescription->id)->lockForUpdate()->firstOrFail();
            $this->assertDraft($prescription);
            $items = $prescription->items()->with('medication')->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['items' => ['Agrega al menos un medicamento a la receta.']]);
            }

            // El peso se retoma al emitir: la dosis por kilo se calcula con el último pesaje real.
            $this->snapshotWeight($prescription);
            $this->assertWeightForPerKg($prescription, $items->all());
            foreach ($items as $item) {
                $this->recalculate($item, $prescription);
            }

            $conflicts = [
                ...$this->conflicts($prescription->patient_id, $items->all()),
                ...$this->contraindications->conflicts($prescription->patient_id, $items->pluck('medication')->filter()->all()),
            ];
            $toRecord = $this->matchOverrides($conflicts, $overrides);

            $previous = $prescription->replaces_id === null ? null : Prescription::query()->whereKey($prescription->replaces_id)->lockForUpdate()->first();
            if ($previous instanceof Prescription) {
                $prescription->code = $previous->code;
                $prescription->version = $previous->version + 1;
            } else {
                $prescription->code = $this->sequences->next('prescription', $prescription->branch_id, true)->formatted('REC');
            }
            $prescription->staff_id = $staff->id;
            $prescription->status = PrescriptionStatus::Issued;
            $prescription->issued_at = CarbonImmutable::now('UTC');
            $prescription->issued_by = Auth::id();
            $prescription->forceFill(['lock_version' => $lockVersion + 1])->saveWithVersion($lockVersion);

            foreach ($toRecord as $override) {
                $common = ['prescription_id' => $prescription->id, 'patient_id' => $prescription->patient_id, 'overridden_by' => Auth::id()];
                $record = isset($override['allergy_id']) ? new AllergyOverride($override + $common) : new ContraindicationOverride($override + $common);
                $record->save();
            }
            if ($previous instanceof Prescription) {
                $this->states->transition($previous, 'status', PrescriptionStatus::Superseded, 'Reemplazada por la versión '.$prescription->version);
            }

            return $prescription;
        });
    }

    /** Crea un borrador con el contenido de una receta emitida; al emitirlo reemplaza a la anterior con el mismo número. */
    public function revise(Prescription $prescription): Prescription
    {
        if ($prescription->status !== PrescriptionStatus::Issued) {
            throw new ApiProblem(409, 'Solo se puede modificar una receta emitida y vigente.', 'prescription_not_issued');
        }
        if (Prescription::query()->where('replaces_id', $prescription->id)->where('status', PrescriptionStatus::Draft->value)->exists()) {
            throw new ApiProblem(409, 'Ya hay una modificación en borrador de esta receta.', 'revision_in_progress');
        }
        $staff = $this->encounters->currentStaff();

        return DB::transaction(function () use ($prescription, $staff): Prescription {
            $draft = new Prescription([
                'patient_id' => $prescription->patient_id, 'encounter_id' => $prescription->encounter_id, 'staff_id' => $staff->id,
                'status' => PrescriptionStatus::Draft, 'version' => $prescription->version + 1, 'replaces_id' => $prescription->id,
                'instructions' => $prescription->instructions, 'created_by' => Auth::id(),
            ]);
            $this->snapshotWeight($draft);
            $draft->save();
            foreach ($prescription->items()->get() as $item) {
                (new PrescriptionItem([
                    'prescription_id' => $draft->id, 'medication_id' => $item->medication_id, 'concentration' => $item->concentration, 'dose_amount' => $item->dose_amount,
                    'dose_unit' => $item->dose_unit, 'route' => $item->route, 'frequency_hours' => $item->frequency_hours,
                    'duration_days' => $item->duration_days, 'quantity' => $item->quantity, 'quantity_unit' => $item->quantity_unit,
                    'instructions' => $item->instructions,
                ]))->save();
            }

            return $draft;
        });
    }

    public function void(Prescription $prescription, string $reason): Prescription
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages(['reason' => ['Indica el motivo de la anulación (mínimo 5 caracteres).']]);
        }
        if ($prescription->status !== PrescriptionStatus::Issued) {
            throw new ApiProblem(409, 'Solo se puede anular una receta emitida y vigente.', 'prescription_not_issued');
        }

        return DB::transaction(function () use ($prescription, $reason): Prescription {
            $prescription->voided_at = CarbonImmutable::now('UTC');
            $prescription->voided_by = Auth::id();
            $prescription->void_reason = $reason;
            $this->states->transition($prescription, 'status', PrescriptionStatus::Void, 'Receta anulada');

            return $prescription;
        });
    }

    /**
     * Avisos que no bloquean: peso viejo o ausente, medicamentos controlados.
     *
     * @return list<array{code: string, message: string}>
     */
    public function warnings(Prescription $prescription): array
    {
        $warnings = [];
        $items = $prescription->items()->with('medication')->get();
        $perKg = $items->contains(fn (PrescriptionItem $item): bool => Dosage::isPerKg($item->dose_unit));
        if ($perKg && $prescription->weight_kg === null) {
            $warnings[] = ['code' => 'weight_missing', 'message' => 'El paciente no tiene un peso registrado: no se puede calcular la dosis por kilo.'];
        } elseif ($prescription->weight_measured_at !== null) {
            $days = (int) config('pharmacy.stale_weight_days', 30);
            if ($prescription->weight_measured_at->lt(CarbonImmutable::now('UTC')->subDays($days))) {
                $warnings[] = ['code' => 'weight_stale', 'message' => "El último peso tiene más de {$days} días ({$prescription->weight_measured_at->format('d/m/Y')}). Conviene pesar de nuevo."];
            }
        }
        $previous = app(AdverseReactions::class)->warningsFor($prescription->patient_id, $items->pluck('medication')->filter()->all());
        foreach ($previous as $message) {
            $warnings[] = ['code' => 'previous_reaction', 'message' => $message];
        }
        $species = Patient::query()->whereKey($prescription->patient_id)->value('species');
        $limits = MedicationDoseLimit::query()->where('species', $species)->whereIn('medication_id', $items->pluck('medication_id'))->get()->keyBy('medication_id');
        $weight = $prescription->weight_kg === null ? null : (float) $prescription->weight_kg;
        foreach ($items as $item) {
            $limit = $limits->get($item->medication_id);
            if ($limit !== null) {
                $warnings = [...$warnings, ...$this->doseWarnings($item, $limit, $weight)];
            }
        }
        foreach ($items as $item) {
            if ($item->medication?->is_controlled === true) {
                $warnings[] = ['code' => 'controlled', 'message' => "{$item->medication->name} es un medicamento controlado."];
            }
        }

        return $warnings;
    }

    /**
     * Avisa (no bloquea) cuando la toma o el total del día pasan el máximo que la clínica fijó para la especie (R4).
     *
     * @return list<array{code: string, message: string}>
     */
    private function doseWarnings(PrescriptionItem $item, MedicationDoseLimit $limit, ?float $weightKg): array
    {
        $perDose = Dosage::perKilo((float) $item->dose_amount, $item->dose_unit, $weightKg, $limit->unit);
        $name = $item->medication->name ?? 'Medicamento';
        if ($perDose === null) {
            return [['code' => 'dose_limit_unchecked', 'message' => "{$name}: no se pudo comparar la dosis con el máximo de la especie. Revísala a mano."]];
        }

        $unit = Dosage::totalUnit($limit->unit).' por kilo';
        $format = fn (float $value): string => rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
        $warnings = [];
        if ($perDose > (float) $limit->max_per_dose + 0.0001) {
            $warnings[] = ['code' => 'dose_above_limit', 'message' => "{$name}: {$format($perDose)} {$unit} por toma supera el máximo de {$format((float) $limit->max_per_dose)} para la especie."];
        }
        if ($limit->max_per_day !== null && $item->frequency_hours !== null) {
            $daily = $perDose * 24 / $item->frequency_hours;
            if ($daily > (float) $limit->max_per_day + 0.0001) {
                $warnings[] = ['code' => 'daily_dose_above_limit', 'message' => "{$name}: {$format($daily)} {$unit} al día supera el máximo diario de {$format((float) $limit->max_per_day)} para la especie."];
            }
        }

        return $warnings;
    }

    /**
     * Medicamentos de la receta que chocan con una alergia vigente a un medicamento del paciente.
     *
     * @param  list<PrescriptionItem>  $items
     * @return list<array{medication_id: string, medication: string, allergy_id: string, substance: string, severity: string}>
     */
    public function conflicts(string $patientId, array $items): array
    {
        $allergies = PatientAllergy::query()->where('patient_id', $patientId)->where('status', 'active')->where('category', 'drug')->get();
        $found = [];
        foreach ($items as $item) {
            $medication = $item->medication ?? Medication::query()->find($item->medication_id);
            if (! $medication instanceof Medication) {
                continue;
            }
            foreach ($allergies as $allergy) {
                if (Substance::matches($medication->active_ingredient_key, $allergy->substance_key)) {
                    $found[] = [
                        'medication_id' => $medication->id, 'medication' => $medication->name, 'allergy_id' => $allergy->id,
                        'substance' => $allergy->substance, 'severity' => $allergy->severity,
                    ];
                }
            }
        }

        return $found;
    }

    /**
     * Cada choque (alergia o contraindicación) necesita un motivo de quien prescribe; sin él la emisión se bloquea y
     * se devuelven todos los choques.
     *
     * @param  list<array<string, string|null>>  $conflicts
     * @param  list<array{medication_id: string, reason: string}>  $overrides
     * @return list<array<string, string>>
     */
    private function matchOverrides(array $conflicts, array $overrides): array
    {
        $reasons = [];
        foreach ($overrides as $override) {
            $reason = trim($override['reason']);
            if (mb_strlen($reason) >= 10) {
                $reasons[(string) $override['medication_id']] = $reason;
            }
        }
        $recorded = [];
        foreach ($conflicts as $conflict) {
            $medicationId = (string) $conflict['medication_id'];
            if (! isset($reasons[$medicationId])) {
                throw new ApiProblem(
                    422,
                    'Hay una alergia o una contraindicación para un medicamento de esta receta. Para continuar, indica el motivo de prescribirlo igualmente.',
                    'safety_block',
                    'Revisa antes de emitir',
                    ['conflicts' => $conflicts],
                );
            }
            $keys = isset($conflict['allergy_id']) ? ['allergy_id'] : ['contraindication_id', 'condition', 'matched'];
            $row = ['medication_id' => $medicationId, 'reason' => $reasons[$medicationId]];
            foreach ($keys as $key) {
                $row[$key] = (string) $conflict[$key];
            }
            $recorded[] = $row;
        }

        return $recorded;
    }

    private function assertCredential(Staff $staff): void
    {
        $valid = Credential::query()->where('staff_id', $staff->id)->where('status', Credential::STATUS_VERIFIED)->get()
            ->contains(fn (Credential $credential): bool => $credential->isValid());
        if (! $valid) {
            throw new ApiProblem(422, 'Para emitir recetas necesitas una credencial profesional verificada y vigente. Pide a la dirección médica que verifique la tuya.', 'credential_required');
        }
    }

    /** Toma el último pesaje del paciente; queda en la receta con su fecha para que se sepa con qué se calculó. */
    private function snapshotWeight(Prescription $prescription): void
    {
        $weight = PatientWeight::query()->where('patient_id', $prescription->patient_id)->orderByDesc('measured_at')->first();
        $prescription->weight_kg = $weight?->weight_kg;
        $prescription->weight_measured_at = $weight?->measured_at;
        $prescription->weight_source = $weight === null ? null : 'patient_weights';
    }

    /**
     * @param  list<PrescriptionItem>  $items
     */
    private function assertWeightForPerKg(Prescription $prescription, array $items): void
    {
        if ($prescription->weight_kg !== null) {
            return;
        }
        foreach ($items as $item) {
            if (Dosage::isPerKg($item->dose_unit)) {
                throw new ApiProblem(422, 'Hay una dosis por kilo y el paciente no tiene un peso registrado. Registra su peso antes de emitir.', 'weight_required');
            }
        }
    }

    private function recalculate(PrescriptionItem $item, Prescription $prescription): void
    {
        $item->concentration = $item->medication?->concentration;
        $item->calculation = $this->calculation((float) $item->dose_amount, $item->dose_unit, $prescription->weight_kg === null ? null : (float) $prescription->weight_kg);
        $item->save();
    }

    /**
     * @return array{weight_kg: float|null, per_dose: float, unit: string}|null
     */
    private function calculation(float $amount, string $unit, ?float $weight): ?array
    {
        if (! Dosage::isPerKg($unit)) {
            return ['weight_kg' => null, 'per_dose' => round($amount, 3), 'unit' => Dosage::totalUnit($unit)];
        }

        return $weight === null ? null : ['weight_kg' => $weight, 'per_dose' => round($amount * $weight, 3), 'unit' => Dosage::totalUnit($unit)];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function normalizedItems(array $rows): array
    {
        if (count($rows) > self::MAX_ITEMS) {
            throw ValidationException::withMessages(['items' => ['Una receta admite hasta '.self::MAX_ITEMS.' medicamentos.']]);
        }
        $ids = collect($rows)->pluck('medication_id')->map(fn (mixed $id): string => (string) $id)->unique()->all();
        $medications = Medication::query()->whereIn('id', $ids)->get()->keyBy('id');
        $normalized = [];
        foreach ($rows as $index => $row) {
            $medication = $medications->get((string) $row['medication_id']);
            if (! $medication instanceof Medication || ! $medication->is_active) {
                throw ValidationException::withMessages(["items.{$index}.medication_id" => ['Ese medicamento no está disponible en el catálogo.']]);
            }
            $normalized[] = $row;
        }

        return $normalized;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function replaceItems(Prescription $prescription, array $items): void
    {
        PrescriptionItem::query()->where('prescription_id', $prescription->id)->delete();
        $weight = $prescription->weight_kg === null ? null : (float) $prescription->weight_kg;
        $concentrations = Medication::query()->whereIn('id', array_column($items, 'medication_id'))->pluck('concentration', 'id');
        foreach ($items as $row) {
            (new PrescriptionItem([
                'prescription_id' => $prescription->id, 'medication_id' => (string) $row['medication_id'],
                'concentration' => $concentrations->get((string) $row['medication_id']),
                'dose_amount' => $row['dose_amount'], 'dose_unit' => (string) $row['dose_unit'], 'route' => (string) $row['route'],
                'frequency_hours' => $row['frequency_hours'] ?? null, 'duration_days' => $row['duration_days'] ?? null,
                'quantity' => $row['quantity'] ?? null, 'quantity_unit' => $row['quantity_unit'] ?? null,
                'instructions' => $this->clean($row['instructions'] ?? null),
                'calculation' => $this->calculation((float) $row['dose_amount'], (string) $row['dose_unit'], $weight),
            ]))->save();
        }
    }

    private function encounterOf(Patient $patient, mixed $encounterId): ?Encounter
    {
        if ($encounterId === null || $encounterId === '') {
            return null;
        }
        $encounter = Encounter::query()->where('patient_id', $patient->id)->whereKey((string) $encounterId)->first();
        if (! $encounter instanceof Encounter) {
            throw ValidationException::withMessages(['encounter_id' => ['Esa consulta no es de este paciente.']]);
        }
        if ($encounter->status === EncounterStatus::Closed) {
            throw new ApiProblem(409, 'La consulta ya está cerrada: no se pueden agregar recetas a ella.', 'encounter_closed');
        }

        return $encounter;
    }

    private function assertPatientOpen(Patient $patient): void
    {
        if ($patient->status !== Patient::STATUS_ACTIVE) {
            throw new ApiProblem(409, 'No se pueden emitir recetas a un paciente fallecido o inactivo.', 'patient_not_active');
        }
    }

    private function assertDraft(Prescription $prescription): void
    {
        if ($prescription->status !== PrescriptionStatus::Draft) {
            throw new ApiProblem(409, 'La receta ya está emitida: no se edita. Modifícala para crear una versión nueva.', 'prescription_not_draft');
        }
    }

    private function clean(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
