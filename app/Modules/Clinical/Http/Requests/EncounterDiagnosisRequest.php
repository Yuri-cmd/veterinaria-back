<?php

namespace App\Modules\Clinical\Http\Requests;

use App\Modules\Clinical\Domain\DiagnosisType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Agregar o cambiar un diagnóstico dentro de una consulta. */
class EncounterDiagnosisRequest extends FormRequest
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

        return [
            'diagnosis_id' => [$creating ? 'required' : 'prohibited', 'string'],
            'type' => [$creating ? 'required' : 'sometimes', Rule::in(array_map(fn (DiagnosisType $type): string => $type->value, DiagnosisType::cases()))],
            'note' => ['nullable', 'string', 'max:300'],
            'is_primary' => ['sometimes', 'boolean'],
        ];
    }
}
