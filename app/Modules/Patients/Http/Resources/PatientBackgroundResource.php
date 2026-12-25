<?php

namespace App\Modules\Patients\Http\Resources;

use App\Modules\Patients\Models\PatientAllergy;
use App\Modules\Patients\Models\PatientHistoryItem;

/** Forma común de un antecedente o una alergia para la API. */
final class PatientBackgroundResource
{
    /**
     * @return array<string, mixed>
     */
    public static function history(PatientHistoryItem $item): array
    {
        return [
            'id' => $item->id,
            'kind' => $item->kind,
            'title' => $item->title,
            'detail' => $item->detail,
            'occurred_on' => $item->occurred_on?->toDateString(),
            'source' => $item->source,
            ...self::common($item),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function allergy(PatientAllergy $allergy): array
    {
        return [
            'id' => $allergy->id,
            'category' => $allergy->category,
            'substance' => $allergy->substance,
            'severity' => $allergy->severity,
            'reaction' => $allergy->reaction,
            'source' => $allergy->source,
            ...self::common($allergy),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function common(PatientHistoryItem|PatientAllergy $record): array
    {
        return [
            'status' => $record->status,
            'status_reason' => $record->status_reason,
            'confirmed_at' => $record->confirmed_at?->toIso8601ZuluString('microsecond'),
            'confirmed_by' => $record->confirmed_by === null ? null : ['id' => $record->confirmed_by, 'name' => $record->confirmer?->name],
            'created_by' => $record->created_by === null ? null : ['id' => $record->created_by, 'name' => $record->creator?->name],
            'created_at' => $record->created_at->toIso8601ZuluString('microsecond'),
            'lock_version' => $record->lock_version,
        ];
    }
}
