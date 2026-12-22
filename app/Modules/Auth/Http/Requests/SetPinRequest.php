<?php

namespace App\Modules\Auth\Http\Requests;

use App\Modules\Auth\Application\Pin\PinPolicy;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

final class SetPinRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'password' => ['required', 'string', 'max:1024'],
            'pin' => [
                'required', 'string', 'confirmed',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $reason = app(PinPolicy::class)->rejection((string) $value);

                    if ($reason !== null) {
                        $fail($reason);
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['pin.confirmed' => 'Los dos PIN no coinciden.'];
    }
}
