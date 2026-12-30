<?php

namespace App\Modules\Clinical\Http\Requests;

use App\Modules\Clinical\Domain\EncounterForm;
use App\Modules\Clinical\Domain\EncounterKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveEncounterRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'lock_version' => ['required', 'integer', 'min:0'],
            'kind' => ['sometimes', Rule::enum(EncounterKind::class)],
            'reason' => ['sometimes', 'nullable', 'string', 'max:500'],
            'reported_by' => ['sometimes', 'nullable', Rule::in(array_keys(EncounterForm::REPORTERS))],
            'assessment' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'severity' => ['sometimes', 'nullable', Rule::in(array_keys(EncounterForm::SEVERITIES))],
            'prognosis' => ['sometimes', 'nullable', Rule::in(array_keys(EncounterForm::PROGNOSES))],
            'plan' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'restricted_note' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'occurred_at' => ['sometimes', 'date'],
            'late_reason' => ['sometimes', 'nullable', 'string', 'max:300'],
            'exam' => ['sometimes', 'array'],
            'exam.*' => ['array'],
            'exam.*.status' => ['sometimes', Rule::in(array_keys(EncounterForm::STATUSES))],
            'exam.*.source' => ['sometimes', Rule::in(array_keys(EncounterForm::SOURCES))],
            'exam.*.finding' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'fields' => ['sometimes', 'array', 'max:100'],
            'fields.*' => ['nullable', 'string', 'max:2000'],
        ];
        foreach (array_keys(EncounterForm::ANAMNESIS) as $field) {
            $rules[$field] = ['sometimes', 'nullable', 'string', 'max:3000'];
        }

        return $rules;
    }
}
