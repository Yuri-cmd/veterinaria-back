<?php

namespace App\Modules\Privacy\Http\Requests;

use App\Modules\Privacy\Domain\PrivacyRequestStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransitionPrivacyRequestRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'to' => ['required', Rule::enum(PrivacyRequestStatus::class)],
            'resolution' => ['nullable', 'string', 'max:2000'],
            'lock_version' => ['required', 'integer', 'min:0'],
        ];
    }
}
