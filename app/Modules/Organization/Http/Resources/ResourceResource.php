<?php

namespace App\Modules\Organization\Http\Resources;

use App\Modules\Organization\Models\Resource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Resource
 */
class ResourceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'area_id' => $this->area_id,
            'name' => $this->name,
            'code' => $this->code,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'capacity' => $this->capacity,
            'is_exclusive' => $this->is_exclusive,
            'is_active' => $this->is_active,
            'lock_version' => $this->lock_version,
        ];
    }
}
