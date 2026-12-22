<?php

namespace App\Modules\Catalog\Http\Requests;

class UpdateCatalogItemRequest extends VersionedCatalogRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'name' => ['sometimes', 'string', 'min:2', 'max:150'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
        ];
    }
}
