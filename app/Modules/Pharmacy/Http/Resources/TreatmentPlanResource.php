<?php

namespace App\Modules\Pharmacy\Http\Resources;

use App\Modules\Pharmacy\Domain\TreatmentStatus;
use App\Modules\Pharmacy\Models\TreatmentPlan;
use App\Modules\Pharmacy\Models\TreatmentPlanEvent;

class TreatmentPlanResource
{
    /**
     * @return array<string, mixed>
     */
    public static function shape(TreatmentPlan $plan): array
    {
        return [
            'id' => $plan->id,
            'title' => $plan->title,
            'instructions' => $plan->instructions,
            'starts_on' => $plan->starts_on->toDateString(),
            'ends_on' => $plan->ends_on?->toDateString(),
            'next_control_on' => $plan->next_control_on?->toDateString(),
            'status' => $plan->status->value,
            'status_label' => $plan->status->label(),
            'status_reason' => $plan->status_reason,
            'transitions' => array_map(fn (TreatmentStatus $next): string => $next->value, $plan->status->allowedTransitions()),
            'prescription_id' => $plan->prescription_id,
            'prescription_code' => $plan->prescription?->code,
            'prescription_status_label' => $plan->prescription?->status->label(),
            'prescription_medications' => $plan->prescription === null ? [] : $plan->prescription->items->map(fn ($item): ?string => $item->medication?->name)->filter()->values()->all(),
            'author' => $plan->author?->name,
            'lock_version' => $plan->lock_version,
            'events' => $plan->events->map(fn (TreatmentPlanEvent $event): array => [
                'id' => $event->id, 'kind' => $event->kind, 'adherence' => $event->adherence, 'note' => $event->note,
                'status_label' => $event->status === null ? null : TreatmentStatus::from($event->status)->label(),
                'author' => $event->author?->name, 'at' => $event->created_at->toIso8601String(),
            ])->values()->all(),
        ];
    }
}
