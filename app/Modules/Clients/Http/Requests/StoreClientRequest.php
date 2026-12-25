<?php

namespace App\Modules\Clients\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreClientRequest extends FormRequest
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
            'kind' => ['required', 'string', 'in:person,company'],
            'full_name' => ['required', 'string', 'min:3', 'max:200'],
            'trade_name' => ['sometimes', 'nullable', 'string', 'max:200'],
            'document_type' => ['required', 'string', 'max:60'],
            'document_number' => ['required', 'string', 'max:20'],
            // La persona que registra confirma que, pese a las coincidencias, es un cliente distinto.
            'acknowledge_duplicates' => ['sometimes', 'boolean'],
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
