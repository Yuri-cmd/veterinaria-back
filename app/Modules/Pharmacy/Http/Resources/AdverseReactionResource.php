<?php

namespace App\Modules\Pharmacy\Http\Resources;

use App\Modules\Pharmacy\Application\AdverseReactions;
use App\Modules\Pharmacy\Models\AdverseReaction;

class AdverseReactionResource
{
    /**
     * @return array<string, mixed>
     */
    public static function shape(AdverseReaction $reaction): array
    {
        return [
            'id' => $reaction->id,
            'medication' => $reaction->medication?->name,
            'active_ingredient' => $reaction->medication?->active_ingredient,
            'severity' => $reaction->severity,
            'severity_label' => AdverseReactions::SEVERITY_LABELS[$reaction->severity] ?? $reaction->severity,
            'description' => $reaction->description,
            'occurred_on' => $reaction->occurred_on->toDateString(),
            'recorded_by' => $reaction->recorder?->name,
            'voided_at' => $reaction->voided_at?->toIso8601String(),
            'void_reason' => $reaction->void_reason,
        ];
    }
}
