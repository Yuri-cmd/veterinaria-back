<?php

namespace App\Modules\Inbox\Http\Requests;

final class CancelTaskRequest extends TaskActionRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'note' => ['required', 'string', 'min:3', 'max:500']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['note.required' => 'Indica por qué se cancela la tarea.', 'note.min' => 'Indica por qué se cancela la tarea.'];
    }
}
