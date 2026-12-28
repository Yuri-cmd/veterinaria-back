<?php

namespace App\Modules\Patients\Http\Resources;

use App\Modules\Patients\Application\GuardianAccess;
use App\Modules\Patients\Application\PatientAge;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientOwner;
use App\Modules\Patients\Models\PatientWeight;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Patient
 */
class PatientResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'species' => $this->species,
            'breed' => $this->breed,
            'sex' => $this->sex,
            'reproductive_status' => $this->reproductive_status,
            'birth_date' => $this->birth_date?->toDateString(),
            'birth_precision' => $this->birth_precision,
            'birth_estimated' => $this->birth_estimated,
            'age' => PatientAge::label($this->birth_date, $this->birth_precision, $this->deceased_at, $this->organization_id),
            'color' => $this->color,
            'microchip' => $this->microchip,
            'tattoo' => $this->tattoo,
            'notes' => $this->notes,
            'status' => $this->status,
            'is_provisional' => (bool) $this->is_provisional,
            'merged_into_id' => $this->merged_into_id,
            'death' => $this->isDeceased() ? [
                'deceased_at' => $this->deceased_at?->toIso8601ZuluString('microsecond'),
                'type' => $this->death_type,
                'cause' => $this->death_cause,
                'place' => $this->death_place,
            ] : null,
            'owners' => $this->owners->map(fn (PatientOwner $owner): array => self::ownerShape($owner))->values(),
            'weights' => $this->weights->take(20)->map(fn (PatientWeight $weight): array => [
                'id' => $weight->id,
                'weight_kg' => $weight->weight_kg,
                'measured_at' => $weight->measured_at->toIso8601ZuluString('microsecond'),
                'note' => $weight->note,
            ])->values(),
            'lock_version' => $this->lock_version,
        ];
    }

    /**
     * Un vínculo del paciente con una persona: quién es, qué puede hacer, con qué respaldo y hasta cuándo.
     *
     * @return array<string, mixed>
     */
    public static function ownerShape(PatientOwner $owner): array
    {
        return [
            'client_id' => $owner->client_id,
            'full_name' => $owner->client?->full_name,
            'is_primary' => $owner->is_primary,
            'relationship' => $owner->relationship,
            'can_pick_up' => $owner->can_pick_up,
            'can_receive_info' => $owner->can_receive_info,
            'can_receive_results' => $owner->can_receive_results,
            'can_authorize_procedures' => $owner->can_authorize_procedures,
            'evidence' => $owner->evidence,
            'starts_at' => $owner->starts_at?->toDateString(),
            'ends_at' => $owner->ends_at?->toDateString(),
            'ended_at' => $owner->ended_at?->toIso8601ZuluString('microsecond'),
            'status' => $owner->statusOn(app(GuardianAccess::class)->today()),
            'granted_at' => $owner->created_at?->toIso8601ZuluString('microsecond'),
        ];
    }
}
