<?php

namespace App\Modules\Clients\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateClientRequest extends FormRequest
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
            'lock_version' => ['required', 'integer', 'min:0'],
            'kind' => ['sometimes', 'string', 'in:person,company'],
            'full_name' => ['sometimes', 'string', 'min:3', 'max:200'],
            'trade_name' => ['sometimes', 'nullable', 'string', 'max:200'],
            'document_type' => ['sometimes', 'string', 'max:60'],
            'document_number' => ['sometimes', 'string', 'max:20'],
            'status' => ['sometimes', 'string', 'in:active,inactive'],
            ...ClientRules::preferences(),
            ...ClientRules::nested(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ClientRules::messages();
    }
}
