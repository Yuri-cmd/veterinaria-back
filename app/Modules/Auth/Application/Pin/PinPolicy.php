<?php

namespace App\Modules\Auth\Application\Pin;

/**
 * Reglas del PIN: 6 dígitos y nada trivial. Un PIN es corto, así que su seguridad real viene de que solo desbloquea
 * una sesión ya iniciada y de que los intentos están limitados; aun así se evitan los más adivinables.
 */
final class PinPolicy
{
    public const LENGTH = 6;

    /**
     * @return string|null el motivo por el que se rechaza, o null si el PIN es aceptable
     */
    public function rejection(string $pin): ?string
    {
        if (preg_match('/^\d{'.self::LENGTH.'}$/', $pin) !== 1) {
            return 'El PIN debe tener exactamente '.self::LENGTH.' dígitos.';
        }

        $digits = array_map('intval', str_split($pin));

        if (count(array_unique($digits)) === 1) {
            return 'Evita repetir el mismo dígito.';
        }

        $steps = [];

        for ($i = 1; $i < count($digits); $i++) {
            $steps[] = $digits[$i] - $digits[$i - 1];
        }

        if (count(array_unique($steps)) === 1 && abs($steps[0]) === 1) {
            return 'Evita secuencias como 123456.';
        }

        return null;
    }
}
