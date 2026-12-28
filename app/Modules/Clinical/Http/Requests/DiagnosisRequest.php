<?php

namespace App\Modules\Clinical\Http\Requests;

use App\Modules\Clinical\Domain\DiagnosisCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Alta y edición de un diagnóstico del catálogo. */
class DiagnosisRequest extends FormRequest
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
        $creating = $this->isMethod('POST');
        $required = $creating ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'min:3', 'max:160'],
            'classification' => [$required, 'string', Rule::in(array_keys(DiagnosisCatalog::CLASSIFICATIONS))],
            'risk' => [$required, 'string', Rule::in(array_keys(DiagnosisCatalog::RISKS))],
            'synonyms' => ['nullable', 'array', 'max:10'],
            'synonyms.*' => ['string', 'min:2', 'max:80'],
            'species' => ['nullable', 'array', 'max:20'],
            'species.*' => ['string', 'max:30'],
            'is_zoonotic' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'replaced_by' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return ['name.min' => 'El nombre del diagnóstico debe tener al menos 3 letras.'];
    }
}
