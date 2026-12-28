<?php

namespace App\Modules\Pharmacy\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Emitir una receta: la versión vista y, si hay alergias, el motivo de prescribir igualmente. */
class IssuePrescriptionRequest extends FormRequest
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
        return [
            'lock_version' => ['required', 'integer', 'min:0'],
            'overrides' => ['nullable', 'array', 'max:15'],
            'overrides.*.medication_id' => ['required', 'string'],
            'overrides.*.reason' => ['required', 'string', 'min:10', 'max:300'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['overrides.*.reason.min' => 'Explica el motivo con al menos 10 caracteres.'];
    }
}
