<?php

namespace App\Modules\Staff\Http\Resources;

use App\Modules\Staff\Models\Credential;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Credential
 */
class CredentialResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'number' => $this->number,
            'status' => $this->status,
            'expires_at' => $this->expires_at?->toDateString(),
            'expired' => $this->isExpired(),
            'valid' => $this->isValid(),
            'verified_at' => $this->verified_at?->toIso8601ZuluString('microsecond'),
        ];
    }
}
