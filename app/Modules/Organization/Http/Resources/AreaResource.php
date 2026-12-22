<?php

namespace App\Modules\Organization\Http\Resources;

use App\Modules\Organization\Models\Area;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Area
 */
class AreaResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'name' => $this->name,
            'code' => $this->code,
            'kind' => $this->kind->value,
            'kind_label' => $this->kind->label(),
            'is_active' => $this->is_active,
            'lock_version' => $this->lock_version,
        ];
    }
}
