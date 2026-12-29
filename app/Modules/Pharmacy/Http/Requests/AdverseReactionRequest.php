<?php

namespace App\Modules\Pharmacy\Http\Requests;

use App\Modules\Patients\Application\BackgroundVocabulary;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdverseReactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Volverlo alergia cambia los antecedentes del paciente: exige además ese permiso.
        return ! $this->boolean('also_allergy') || ($this->user()?->can('patients.background.manage') ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'patient_id' => ['required', 'string'],
            'medication_id' => ['required', 'string'],
            'prescription_id' => ['nullable', 'string'],
            'severity' => ['required', Rule::in(BackgroundVocabulary::SEVERITIES)],
            'description' => ['required', 'string', 'min:5', 'max:1000'],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('America/Lima')->toDateString()],
            'also_allergy' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'severity.required' => 'Indica la gravedad.',
            'description.required' => 'Describe lo que le pasó.',
            'description.min' => 'Describe lo que le pasó.',
            'occurred_on.before_or_equal' => 'La fecha no puede ser futura.',
        ];
    }
}
