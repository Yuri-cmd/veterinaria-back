<?php

namespace App\Core\Reasons;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Regla de validación: el valor es un código de motivo activo de la categoría. */
final class ValidReasonCode implements ValidationRule
{
    public function __construct(private readonly string $category) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $valid = is_string($value) && app(ReasonCodes::class)->available($this->category)->contains('code', $value);

        if (! $valid) {
            $fail('Elige un motivo de la lista.');
        }
    }
}
