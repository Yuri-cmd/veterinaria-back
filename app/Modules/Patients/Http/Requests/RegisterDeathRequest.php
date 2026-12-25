<?php

namespace App\Modules\Patients\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RegisterDeathRequest extends FormRequest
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
            'deceased_at' => ['required', 'date'],
            'death_type' => ['required', 'string', 'in:natural,euthanasia,accident,unknown'],
            'death_cause' => ['sometimes', 'nullable', 'string', 'max:255'],
            'death_place' => ['sometimes', 'nullable', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['death_type.required' => 'Elige cómo ocurrió.', 'deceased_at.required' => 'Indica la fecha del fallecimiento.'];
    }
}
