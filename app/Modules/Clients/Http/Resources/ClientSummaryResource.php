<?php

namespace App\Modules\Clients\Http\Resources;

use App\Modules\Clients\Models\Client;
use App\Modules\Clients\Models\ClientContact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Fila de la lista y de la búsqueda: lo justo para reconocer al cliente y su contacto principal.
 *
 * @mixin Client
 */
class ClientSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $primary = fn (string $type): ?ClientContact => $this->contacts->first(fn (ClientContact $contact): bool => $contact->type === $type && $contact->is_primary);
        $phone = $primary('phone') ?? $primary('whatsapp');

        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'full_name' => $this->full_name,
            'trade_name' => $this->trade_name,
            'document_type' => $this->document_type,
            'document_number' => $this->document_number,
            'status' => $this->status,
            'primary_phone' => $phone?->value,
            'primary_email' => $primary('email')?->value,
        ];
    }
}
