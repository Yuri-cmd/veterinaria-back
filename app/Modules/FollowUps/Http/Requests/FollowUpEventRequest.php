<?php

namespace App\Modules\FollowUps\Http\Requests;

use App\Modules\FollowUps\Domain\FollowUpVocabulary;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FollowUpEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        // La evaluación clínica solo la escribe quien puede escribir en la historia.
        return $this->input('kind') !== 'assessment' || ($this->user()?->can('clinical.encounter.edit') ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(FollowUpVocabulary::EVENT_KINDS)],
            'channel' => ['nullable', 'required_if:kind,contact,message', Rule::in(FollowUpVocabulary::CHANNELS)],
            'reached' => ['nullable', 'required_if:kind,contact', 'boolean'],
            'note' => ['nullable', 'required_if:kind,assessment,note', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['note.required_if' => 'Escribe la nota.', 'channel.required_if' => 'Elige el medio.', 'reached.required_if' => 'Indica si respondió.'];
    }
}
