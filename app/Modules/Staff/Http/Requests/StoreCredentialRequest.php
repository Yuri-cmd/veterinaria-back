<?php

namespace App\Modules\Staff\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreCredentialRequest extends FormRequest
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
            'number' => ['required', 'string', 'max:30', 'regex:/^[0-9A-Za-z-]+$/'],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ];
    }
}
