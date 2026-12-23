<?php

namespace App\Modules\Staff\Http\Resources;

use App\Modules\Staff\Models\Staff;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Staff
 */
class StaffResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'full_name' => $this->full_name,
            'document_type' => $this->document_type,
            'document_number' => $this->document_number,
            'job_title' => $this->job_title,
            'user_id' => $this->user_id,
            'user' => $this->user === null ? null : ['id' => $this->user->id, 'name' => $this->user->name, 'email' => $this->user->email, 'status' => $this->user->status],
            'status' => $this->status,
            'hired_at' => $this->hired_at?->toDateString(),
            'terminated_at' => $this->terminated_at?->toIso8601ZuluString('microsecond'),
            'specialties' => $this->specialtyCodes(),
            'professional_credential_valid' => $this->hasValidProfessionalCredential(),
            'credentials' => CredentialResource::collection($this->credentials),
            'lock_version' => $this->lock_version,
        ];
    }
}
