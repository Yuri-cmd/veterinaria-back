<?php

namespace App\Modules\Clients\Http\Resources;

use App\Modules\Clients\Models\Client;
use App\Modules\Clients\Models\ClientAddress;
use App\Modules\Clients\Models\ClientContact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Client
 */
class ClientResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'full_name' => $this->full_name,
            'trade_name' => $this->trade_name,
            'document_type' => $this->document_type,
            'document_number' => $this->document_number,
            'status' => $this->status,
            'preferred_channel' => $this->preferred_channel,
            'preferred_schedule' => $this->preferred_schedule,
            'operational_opt_in' => $this->operational_opt_in,
            'marketing_opt_in' => $this->marketing_opt_in,
            'marketing_opt_in_at' => $this->marketing_opt_in_at?->toIso8601ZuluString('microsecond'),
            'contacts' => $this->contacts->map(fn (ClientContact $contact): array => [
                'id' => $contact->id, 'type' => $contact->type, 'value' => $contact->value, 'normalized_value' => $contact->normalized_value,
                'label' => $contact->label, 'is_primary' => $contact->is_primary,
            ])->values(),
            'addresses' => $this->addresses->map(fn (ClientAddress $address): array => [
                'id' => $address->id, 'label' => $address->label, 'line' => $address->line, 'ubigeo_code' => $address->ubigeo_code,
                'reference' => $address->reference, 'is_primary' => $address->is_primary,
            ])->values(),
            'lock_version' => $this->lock_version,
        ];
    }
}
