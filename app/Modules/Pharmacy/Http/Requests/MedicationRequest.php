<?php

namespace App\Modules\Pharmacy\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Alta y edición de un medicamento del catálogo. */
class MedicationRequest extends FormRequest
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
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'min:3', 'max:160'],
            'active_ingredient' => [$required, 'string', 'min:3', 'max:160'],
            'form' => [$required, 'string', 'min:3', 'max:40'],
            'concentration' => ['nullable', 'string', 'max:60'],
            'presentation' => ['nullable', 'string', 'max:100'],
            'is_controlled' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
