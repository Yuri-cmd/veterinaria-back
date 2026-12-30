<?php

namespace App\Modules\Pharmacy\Http\Resources;

use App\Modules\Pharmacy\Models\Medication;
use App\Modules\Pharmacy\Models\Prescription;
use App\Modules\Pharmacy\Models\PrescriptionItem;

/** Forma de una receta, sus líneas y el catálogo de medicamentos para la API. */
final class PrescriptionResource
{
    /**
     * @param  list<array{code: string, message: string}>  $warnings
     * @return array<string, mixed>
     */
    public static function shape(Prescription $prescription, array $warnings = []): array
    {
        $prescription->loadMissing(['items.medication', 'prescriber', 'overrides', 'contraindicationOverrides']);

        return [
            'id' => $prescription->id,
            'code' => $prescription->code,
            'version' => $prescription->version,
            'replaces_id' => $prescription->replaces_id,
            'status' => $prescription->status->value,
            'status_label' => $prescription->status->label(),
            'patient_id' => $prescription->patient_id,
            'encounter_id' => $prescription->encounter_id,
            'prescriber' => $prescription->prescriber === null ? null : ['id' => $prescription->prescriber->id, 'name' => $prescription->prescriber->full_name],
            'weight_kg' => $prescription->weight_kg === null ? null : (float) $prescription->weight_kg,
            'weight_measured_at' => $prescription->weight_measured_at?->toIso8601String(),
            'instructions' => $prescription->instructions,
            'issued_at' => $prescription->issued_at?->toIso8601String(),
            'voided_at' => $prescription->voided_at?->toIso8601String(),
            'void_reason' => $prescription->void_reason,
            'lock_version' => $prescription->lock_version,
            'created_at' => $prescription->created_at->toIso8601String(),
            'allergy_overrides' => $prescription->overrides->count(),
            'contraindication_overrides' => $prescription->contraindicationOverrides->count(),
            'items' => $prescription->items->map(self::item(...))->all(),
            'warnings' => $warnings,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function item(PrescriptionItem $item): array
    {
        return [
            'id' => $item->id,
            'medication' => $item->medication === null ? null : self::medication($item->medication),
            'concentration' => $item->concentration,
            'dose_amount' => (float) $item->dose_amount,
            'dose_unit' => $item->dose_unit,
            'route' => $item->route,
            'frequency_hours' => $item->frequency_hours,
            'duration_days' => $item->duration_days,
            'quantity' => $item->quantity === null ? null : (float) $item->quantity,
            'quantity_unit' => $item->quantity_unit,
            'instructions' => $item->instructions,
            'calculation' => $item->calculation,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function medication(Medication $medication): array
    {
        return [
            'id' => $medication->id,
            'name' => $medication->name,
            'active_ingredient' => $medication->active_ingredient,
            'form' => $medication->form,
            'concentration' => $medication->concentration,
            'presentation' => $medication->presentation,
            'is_controlled' => $medication->is_controlled,
            'is_active' => $medication->is_active,
            'dose_limits' => $medication->relationLoaded('doseLimits') ? $medication->doseLimits->map(fn ($limit): array => [
                'species' => $limit->species, 'unit' => $limit->unit, 'max_per_dose' => (float) $limit->max_per_dose,
                'max_per_day' => $limit->max_per_day === null ? null : (float) $limit->max_per_day,
            ])->values()->all() : [],
        ];
    }
}
