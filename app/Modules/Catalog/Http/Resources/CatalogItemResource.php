<?php

namespace App\Modules\Catalog\Http\Resources;

use App\Core\Catalogs\CatalogItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CatalogItem
 */
class CatalogItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'parent_code' => $this->parent_code,
            'attributes' => $this->attributes_json ?? (object) [],
            'is_active' => $this->is_active,
            'is_system' => $this->organization_id === null,
            'sort_order' => $this->sort_order,
            'lock_version' => $this->lock_version,
        ];
    }
}
