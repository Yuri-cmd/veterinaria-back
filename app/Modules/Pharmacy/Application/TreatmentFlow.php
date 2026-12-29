<?php

namespace App\Modules\Pharmacy\Application;

use App\Core\Http\ApiProblem;
use App\Models\User;
use App\Modules\Patients\Models\Patient;
use App\Modules\Pharmacy\Domain\AdministrationStatus;
use App\Modules\Pharmacy\Domain\PrescriptionStatus;
use App\Modules\Pharmacy\Models\MedicationAdministration;
use App\Modules\Pharmacy\Models\MedicationDispensation;
use App\Modules\Pharmacy\Models\Prescription;
use App\Modules\Pharmacy\Models\PrescriptionItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lo recetado, lo entregado y lo efectivamente administrado son tres hechos distintos (C04): emitir una receta no crea
 * ninguno de los otros dos, y entregar un medicamento no lo marca como administrado. Solo se registra sobre recetas
 * emitidas y vigentes; los registros no se borran, un error se anula con motivo.
 */
final class TreatmentFlow
{
    /** Tolerancia sobre la dosis calculada antes de avisar que se dio de más. */
    private const DOSE_TOLERANCE = 1.10;

    /** Margen para relojes distintos: una toma no puede registrarse en el futuro. */
    private const FUTURE_MINUTES = 5;

    /**
     * @param  array{prescription_item_id: string, quantity: float|int|string, quantity_unit: string, note?: string|null}  $data
     */
    public function dispense(Prescription $prescription, array $data): MedicationDispensation
    {
        $this->assertActive($prescription);
        $item = $this->itemOf($prescription, (string) $data['prescription_item_id']);

        return DB::transaction(function () use ($prescription, $item, $data): MedicationDispensation {
            $row = new MedicationDispensation([
                'prescription_id' => $prescription->id, 'prescription_item_id' => $item->id, 'patient_id' => $prescription->patient_id,
                'quantity' => $data['quantity'], 'quantity_unit' => (string) $data['quantity_unit'], 'note' => $this->clean($data['note'] ?? null),
                'dispensed_at' => CarbonImmutable::now('UTC'), 'dispensed_by' => Auth::id(),
            ]);
            $row->save();

            return $row;
        });
    }

    /**
     * @param  array{prescription_item_id: string, status: string, administered_at?: string|null, dose_amount?: float|int|string|null, dose_unit?: string|null, route?: string|null, reason?: string|null, note?: string|null}  $data
     * @return array{administration: MedicationAdministration, warnings: list<array{code: string, message: string}>}
     */
    public function administer(Prescription $prescription, array $data): array
    {
        $this->assertActive($prescription);
        $this->assertPatientActive($prescription->patient_id);
        $item = $this->itemOf($prescription, (string) $data['prescription_item_id']);
        $status = AdministrationStatus::from((string) $data['status']);
        $when = $this->momentOf($data['administered_at'] ?? null);
        $given = $status === AdministrationStatus::Given;

        return DB::transaction(function () use ($prescription, $item, $data, $status, $when, $given): array {
            $row = new MedicationAdministration([
                'prescription_id' => $prescription->id, 'prescription_item_id' => $item->id, 'patient_id' => $prescription->patient_id,
                'encounter_id' => $prescription->encounter_id, 'status' => $status, 'administered_at' => $when,
                'dose_amount' => $given ? $data['dose_amount'] : null, 'dose_unit' => $given ? $data['dose_unit'] : null,
                'route' => $given ? ($data['route'] ?? $item->route) : null,
                'reason' => $given ? null : $this->clean($data['reason'] ?? null), 'note' => $this->clean($data['note'] ?? null),
                'administered_by' => Auth::id(),
            ]);
            $row->save();

            return ['administration' => $row, 'warnings' => $given ? $this->doseWarnings($item, (float) $data['dose_amount'], (string) $data['dose_unit']) : []];
        });
    }

    public function void(MedicationAdministration $administration, string $reason): MedicationAdministration
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages(['reason' => ['Indica el motivo (mínimo 5 caracteres).']]);
        }
        if ($administration->voided_at !== null) {
            throw new ApiProblem(409, 'Ese registro ya está anulado.', 'administration_voided');
        }
        $administration->voided_at = CarbonImmutable::now('UTC');
        $administration->voided_by = Auth::id();
        $administration->void_reason = $reason;
        $administration->save();

        return $administration;
    }

    /** Una entrega mal registrada no se borra: queda anulada con su motivo. */
    public function voidDispensation(MedicationDispensation $dispensation, string $reason): MedicationDispensation
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages(['reason' => ['Indica el motivo (mínimo 5 caracteres).']]);
        }
        if ($dispensation->voided_at !== null) {
            throw new ApiProblem(409, 'Ese registro ya está anulado.', 'dispensation_voided');
        }
        $dispensation->voided_at = CarbonImmutable::now('UTC');
        $dispensation->voided_by = Auth::id();
        $dispensation->void_reason = $reason;
        $dispensation->save();

        return $dispensation;
    }

    /**
     * Entregas y tomas de una receta, de la más reciente a la más antigua, con el nombre de quien las registró.
     *
     * @return array{dispensations: list<array<string, mixed>>, administrations: list<array<string, mixed>>}
     */
    public function history(Prescription $prescription): array
    {
        $dispensations = MedicationDispensation::query()->where('prescription_id', $prescription->id)->orderByDesc('dispensed_at')->get();
        $administrations = MedicationAdministration::query()->where('prescription_id', $prescription->id)->orderByDesc('administered_at')->get();
        $names = User::query()->whereIn('id', $dispensations->pluck('dispensed_by')->merge($administrations->pluck('administered_by'))->filter()->unique()->all())->pluck('name', 'id');

        return [
            'dispensations' => $dispensations->map(fn (MedicationDispensation $row): array => [
                'id' => $row->id, 'prescription_item_id' => $row->prescription_item_id, 'quantity' => (float) $row->quantity, 'quantity_unit' => $row->quantity_unit,
                'note' => $row->note, 'dispensed_at' => $row->dispensed_at->toIso8601String(), 'by' => $names[$row->dispensed_by] ?? null,
                'voided_at' => $row->voided_at?->toIso8601String(), 'void_reason' => $row->void_reason,
            ])->all(),
            'administrations' => $administrations->map(fn (MedicationAdministration $row): array => [
                'id' => $row->id, 'prescription_item_id' => $row->prescription_item_id, 'status' => $row->status->value, 'status_label' => $row->status->label(),
                'administered_at' => $row->administered_at->toIso8601String(), 'dose_amount' => $row->dose_amount === null ? null : (float) $row->dose_amount,
                'dose_unit' => $row->dose_unit, 'route' => $row->route, 'reason' => $row->reason, 'note' => $row->note, 'by' => $names[$row->administered_by] ?? null,
                'voided_at' => $row->voided_at?->toIso8601String(), 'void_reason' => $row->void_reason,
            ])->all(),
        ];
    }

    /**
     * @return list<array{code: string, message: string}>
     */
    private function doseWarnings(PrescriptionItem $item, float $dose, string $unit): array
    {
        $expected = $item->calculation;
        if ($expected === null || $unit !== $expected['unit'] || $dose <= (float) $expected['per_dose'] * self::DOSE_TOLERANCE) {
            return [];
        }

        return [['code' => 'dose_above_prescribed', 'message' => "La dosis registrada ({$dose} {$unit}) es mayor que la recetada ({$expected['per_dose']} {$expected['unit']}). Verifica que sea correcta."]];
    }

    private function momentOf(?string $value): CarbonImmutable
    {
        $now = CarbonImmutable::now('UTC');
        if ($value === null || $value === '') {
            return $now;
        }
        $moment = CarbonImmutable::parse($value)->utc();
        if ($moment->gt($now->addMinutes(self::FUTURE_MINUTES))) {
            throw ValidationException::withMessages(['administered_at' => ['La hora no puede estar en el futuro.']]);
        }

        return $moment;
    }

    private function itemOf(Prescription $prescription, string $itemId): PrescriptionItem
    {
        $item = PrescriptionItem::query()->where('prescription_id', $prescription->id)->whereKey($itemId)->first();
        if (! $item instanceof PrescriptionItem) {
            throw ValidationException::withMessages(['prescription_item_id' => ['Ese medicamento no es de esta receta.']]);
        }

        return $item;
    }

    private function assertActive(Prescription $prescription): void
    {
        if ($prescription->status !== PrescriptionStatus::Issued) {
            throw new ApiProblem(409, 'Solo se registra sobre una receta emitida y vigente.', 'prescription_not_active');
        }
    }

    private function assertPatientActive(string $patientId): void
    {
        $patient = Patient::query()->findOrFail($patientId);
        if ($patient->status !== Patient::STATUS_ACTIVE) {
            throw new ApiProblem(409, 'No se registran tomas a un paciente fallecido o inactivo.', 'patient_not_active');
        }
    }

    private function clean(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
