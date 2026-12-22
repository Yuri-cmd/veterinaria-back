<?php

namespace App\Modules\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VersionedCatalogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['lock_version' => ['nullable', 'integer', 'min:0']];
    }

    /** Versión que vio quien edita; sin ella (primera edición de un elemento del sistema) no se compara. */
    public function expectedVersion(): ?int
    {
        return $this->filled('lock_version') ? $this->integer('lock_version') : null;
    }
}
