<?php

namespace App\Modules\FollowUps\Http\Requests;

use App\Core\Catalogs\InCatalog;
use App\Modules\FollowUps\Domain\FollowUpVocabulary;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FollowUpRequest extends FormRequest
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
            'patient_id' => ['required', 'string'],
            'type' => ['required', 'string', new InCatalog('follow_up_type')],
            'reason' => ['required', 'string', 'min:5', 'max:300'],
            'priority' => ['nullable', Rule::in(FollowUpVocabulary::PRIORITIES)],
            'due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now('America/Lima')->toDateString()],
            'assignee' => ['required', Rule::in(FollowUpVocabulary::ASSIGNEES)],
            'source_type' => ['nullable', Rule::in(['encounter', 'treatment_plan'])],
            'source_id' => ['required_with:source_type', 'nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Escribe qué hay que controlar.',
            'reason.min' => 'Escribe qué hay que controlar.',
            'due_on.after_or_equal' => 'La fecha no puede ser pasada.',
        ];
    }
}
