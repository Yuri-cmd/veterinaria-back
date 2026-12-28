<?php

namespace App\Modules\Patients\Http\Requests;

use App\Modules\Patients\Domain\GuardianScope;
use App\Modules\Patients\Models\IdentityVerification;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IdentityVerificationRequest extends FormRequest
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
            'client_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'scope' => ['required', Rule::in(array_map(fn (GuardianScope $scope): string => $scope->value, GuardianScope::cases()))],
            'channel' => ['required', Rule::in(IdentityVerification::CHANNELS)],
            'method' => ['required', Rule::in(IdentityVerification::METHODS)],
            'caller_phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'note' => ['sometimes', 'nullable', 'string', 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'scope.required' => 'Indica qué información pide.',
            'channel.required' => 'Indica por dónde la pide.',
            'method.required' => 'Indica cómo se comprobó quién es.',
        ];
    }
}
