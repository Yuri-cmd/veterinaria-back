<?php

namespace App\Modules\Auth\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class UnlockRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'pin' => ['nullable', 'string', 'max:12', 'required_without:password'],
            'password' => ['nullable', 'string', 'max:1024', 'required_without:pin'],
        ];
    }
}
