<?php

namespace App\Modules\Patients\Http\Requests;

use App\Modules\Patients\Application\BackgroundVocabulary;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Alta (POST) y edición (PUT) de una alergia. La edición exige la versión que la persona vio. */
class PatientAllergyRequest extends FormRequest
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
        $editing = $this->isMethod('PUT');

        return [
            'category' => ['required', Rule::in(BackgroundVocabulary::ALLERGY_CATEGORIES)],
            'substance' => ['required', 'string', 'min:2', 'max:120'],
            'severity' => ['required', Rule::in(BackgroundVocabulary::SEVERITIES)],
            'reaction' => ['sometimes', 'nullable', 'string', 'max:500'],
            'source' => ['required', Rule::in(BackgroundVocabulary::SOURCES)],
            'confirm' => ['sometimes', 'boolean'],
            ...($editing ? [
                'status' => ['sometimes', Rule::in(BackgroundVocabulary::STATUSES)],
                'status_reason' => ['required_if:status,entered_in_error', 'nullable', 'string', 'min:5', 'max:200'],
                'lock_version' => ['required', 'integer', 'min:0'],
            ] : []),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'category.required' => 'Elige el tipo de alergia.',
            'substance.required' => 'Escribe el principio activo o la sustancia.',
            'substance.min' => 'Escribe al menos 2 letras.',
            'severity.required' => 'Indica la gravedad.',
            'source.required' => 'Indica de dónde viene el dato.',
            'status_reason.required_if' => 'Explica por qué se marca como error (mínimo 5 letras).',
            'status_reason.min' => 'Explica por qué se marca como error (mínimo 5 letras).',
        ];
    }
}
