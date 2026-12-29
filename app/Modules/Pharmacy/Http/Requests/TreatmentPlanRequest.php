<?php

namespace App\Modules\Pharmacy\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TreatmentPlanRequest extends FormRequest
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
        $creating = $this->isMethod('post');

        return [
            ...($creating ? [
                'patient_id' => ['required', 'string'],
                'encounter_id' => ['nullable', 'string'],
                'prescription_id' => ['nullable', 'string'],
            ] : ['lock_version' => ['required', 'integer', 'min:0']]),
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'instructions' => ['nullable', 'string', 'max:2000'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'next_control_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Ponle un nombre al plan.',
            'ends_on.after_or_equal' => 'No puede terminar antes de empezar.',
            'next_control_on.after_or_equal' => 'El control no puede ser antes del inicio.',
        ];
    }
}
