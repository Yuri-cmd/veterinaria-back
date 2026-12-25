<?php

namespace App\Modules\Clients\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DuplicateCheckRequest extends FormRequest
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
            'full_name' => ['required', 'string', 'min:2', 'max:200'],
            'document_type' => ['sometimes', 'nullable', 'string', 'max:60'],
            'document_number' => ['sometimes', 'nullable', 'string', 'max:20'],
            'contacts' => ['sometimes', 'array', 'max:10'],
            'contacts.*.type' => ['required', 'string', 'in:phone,whatsapp,email'],
            'contacts.*.value' => ['required', 'string', 'max:190'],
            'ignore_id' => ['sometimes', 'nullable', 'string', 'size:26'],
        ];
    }
}
