<?php

namespace App\Modules\Inbox\Http\Resources;

use App\Core\Tasks\Alert;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Alert
 */
final class AlertResource extends JsonResource
{
    /**
     * @return array{id: string, type: string, source: string, severity: string, title: string, body: string|null, requires_ack: bool, acknowledged: bool, acknowledged_at: string|null, subject_type: string|null, subject_id: string|null, created_at: string|null}
     */
    public function toArray(Request $request): array
    {
        /** @var Alert $alert */
        $alert = $this->resource;

        return [
            'id' => $alert->id,
            'type' => $alert->type,
            'source' => $alert->source,
            'severity' => $alert->severity->value,
            'title' => $alert->title,
            'body' => $alert->body,
            'requires_ack' => $alert->requires_ack,
            'acknowledged' => $alert->isAcknowledged(),
            'acknowledged_at' => $alert->acknowledged_at?->toIso8601String(),
            'subject_type' => $alert->subject_type,
            'subject_id' => $alert->subject_id,
            'created_at' => $alert->created_at?->toIso8601String(),
        ];
    }
}
