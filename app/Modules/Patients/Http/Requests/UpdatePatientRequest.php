<?php

namespace App\Modules\Patients\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePatientRequest extends FormRequest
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
            'name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'species' => ['sometimes', 'string', 'max:60'],
            'status' => ['sometimes', 'string', 'in:active,inactive'],
            ...PatientRules::fields(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return PatientRules::messages();
    }
}
