<?php

namespace App\Modules\Privacy\Http\Resources;

use App\Modules\Privacy\Domain\BusinessDays;
use App\Modules\Privacy\Models\PrivacyRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PrivacyRequest
 */
class PrivacyRequestResource extends JsonResource
{
    /** «Hoy» de la clínica como fecha; lo fija el controlador una vez por respuesta. */
    public static ?CarbonImmutable $today = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $today = self::$today ?? CarbonImmutable::parse(CarbonImmutable::now()->toDateString());
        $open = $this->status->isOpen();
        $daysLeft = $open ? BusinessDays::between($today, $this->due_on) : null;

        return [
            'id' => $this->id,
            'code' => $this->code,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'channel' => $this->channel,
            'received_on' => $this->received_on->toDateString(),
            'due_on' => $this->due_on->toDateString(),
            // Días hábiles que quedan (negativo si ya se pasó el plazo); nulo si la solicitud ya se cerró.
            'days_left' => $daysLeft,
            'overdue' => $daysLeft !== null && $daysLeft < 0,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'client' => $this->relationLoaded('client') && $this->client !== null
                ? ['id' => $this->client->id, 'name' => $this->client->full_name, 'document' => $this->client->document_number]
                : null,
            'requester_name' => $this->requester_name,
            'detail' => $this->detail,
            'identity_check' => $this->identity_check,
            'resolution' => $this->resolution,
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'resolved_by' => $this->relationLoaded('resolver') ? $this->resolver?->name : null,
            'created_at' => $this->created_at?->toIso8601String(),
            'lock_version' => $this->lock_version,
        ];
    }
}
