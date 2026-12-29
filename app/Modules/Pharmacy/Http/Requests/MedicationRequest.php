<?php

namespace App\Modules\Pharmacy\Http\Requests;

use App\Modules\Pharmacy\Domain\Dosage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'form' => [$required, Rule::in(Dosage::FORMS)],
            'concentration' => ['nullable', 'string', 'max:60'],
            'presentation' => ['nullable', 'string', 'max:100'],
            'is_controlled' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
