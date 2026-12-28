<?php

namespace App\Modules\Patients\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Alta (POST) y edición (PUT) de un responsable alterno. La evidencia es obligatoria: toda autorización tiene respaldo. */
class GuardianRequest extends FormRequest
{
    public const RELATIONSHIPS = ['family', 'caretaker', 'breeder', 'other'];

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
            ...($this->isMethod('POST') ? ['client_id' => ['required', 'string', 'size:26']] : []),
            'relationship' => ['required', Rule::in(self::RELATIONSHIPS)],
            'can_pick_up' => ['sometimes', 'boolean'],
            'can_receive_info' => ['sometimes', 'boolean'],
            'can_receive_results' => ['sometimes', 'boolean'],
            'can_authorize_procedures' => ['sometimes', 'boolean'],
            'evidence' => ['required', 'string', 'min:3', 'max:200'],
            'starts_at' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'ends_at' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:starts_at'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'client_id.required' => 'Elige a la persona.',
            'relationship.required' => 'Indica qué relación tiene con el paciente.',
            'evidence.required' => 'Indica con qué se respalda la autorización.',
            'evidence.min' => 'Cuéntanos un poco más: con qué se respalda.',
            'ends_at.after_or_equal' => 'El término no puede ser antes del inicio.',
        ];
    }
}
