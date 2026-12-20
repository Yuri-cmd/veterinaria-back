<?php

namespace App\Core\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * RUC peruano: 11 dígitos, prefijo de tipo de contribuyente válido y dígito verificador (módulo 11 de SUNAT).
 */
final class ValidRuc implements ValidationRule
{
    private const WEIGHTS = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];

    private const PREFIXES = ['10', '15', '16', '17', '20'];

    public static function passes(mixed $value): bool
    {
        if (! is_string($value) || ! preg_match('/^\d{11}$/', $value)) {
            return false;
        }

        if (! in_array(substr($value, 0, 2), self::PREFIXES, true)) {
            return false;
        }

        $sum = 0;
        foreach (self::WEIGHTS as $i => $weight) {
            $sum += (int) $value[$i] * $weight;
        }

        $check = (11 - ($sum % 11)) % 10;

        return $check === (int) $value[10];
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::passes($value)) {
            $fail('El RUC no es válido.');
        }
    }
}
