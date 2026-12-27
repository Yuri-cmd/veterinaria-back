<?php

namespace App\Modules\Patients\Http\Resources;

use App\Modules\Patients\Application\PatientAge;
use App\Modules\Patients\Models\Patient;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Patient
 */
class PatientSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $primary = $this->owners->firstWhere('is_primary', true) ?? $this->owners->first();

        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'species' => $this->species,
            'breed' => $this->breed,
            'sex' => $this->sex,
            'age' => PatientAge::label($this->birth_date, $this->birth_precision, null, $this->organization_id),
            'status' => $this->status,
            'is_provisional' => (bool) $this->is_provisional,
            'microchip' => $this->microchip,
            // Importancia de la alerta más alta del paciente (info, warning o critical); null si no tiene.
            'alert_level' => $this->resource->getAttribute('alert_level'),
            'primary_owner' => $primary?->client === null ? null : ['id' => $primary->client->id, 'full_name' => $primary->client->full_name],
        ];
    }
}
