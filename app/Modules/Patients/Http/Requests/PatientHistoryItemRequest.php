<?php

namespace App\Modules\Patients\Http\Requests;

use App\Modules\Patients\Application\BackgroundVocabulary;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Alta (POST) y edición (PUT) de un antecedente. La edición exige la versión que la persona vio. */
class PatientHistoryItemRequest extends FormRequest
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
            'kind' => ['required', Rule::in(BackgroundVocabulary::KINDS)],
            'title' => ['required', 'string', 'min:3', 'max:200'],
            'detail' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'occurred_on' => ['sometimes', 'nullable', 'date', 'before_or_equal:today'],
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
            'kind.required' => 'Elige el tipo de antecedente.',
            'title.required' => 'Escribe de qué se trata.',
            'title.min' => 'Escribe al menos 3 letras.',
            'source.required' => 'Indica de dónde viene el dato.',
            'occurred_on.before_or_equal' => 'La fecha no puede ser futura.',
            'status_reason.required_if' => 'Explica por qué se marca como error (mínimo 5 letras).',
            'status_reason.min' => 'Explica por qué se marca como error (mínimo 5 letras).',
        ];
    }
}
