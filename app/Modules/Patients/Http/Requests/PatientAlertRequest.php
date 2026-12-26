<?php

namespace App\Modules\Patients\Http\Requests;

use App\Modules\Patients\Application\BackgroundVocabulary;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Alta (POST) y edición (PUT) de una alerta manual. La edición exige la versión que la persona vio. */
class PatientAlertRequest extends FormRequest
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
            'kind' => ['required', Rule::in(BackgroundVocabulary::ALERT_KINDS)],
            'severity' => ['required', Rule::in(BackgroundVocabulary::ALERT_SEVERITIES)],
            'title' => ['required', 'string', 'min:3', 'max:120'],
            'detail' => ['sometimes', 'nullable', 'string', 'max:500'],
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
            'kind.required' => 'Elige el tipo de alerta.',
            'severity.required' => 'Indica qué tan importante es.',
            'title.required' => 'Escribe en pocas palabras qué hay que tener en cuenta.',
            'title.min' => 'Escribe al menos 3 letras.',
            'status_reason.required_if' => 'Explica por qué se marca como error (mínimo 5 letras).',
            'status_reason.min' => 'Explica por qué se marca como error (mínimo 5 letras).',
        ];
    }
}
