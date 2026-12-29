<?php

namespace App\Modules\Pharmacy\Domain;

/** Cuándo dos claves de principio activo se refieren a lo mismo (sirve para alergias y reacciones previas). */
final class Substance
{
    private const MIN_MATCH = 5;

    public static function matches(string $first, string $second): bool
    {
        if ($first === '' || $second === '') {
            return false;
        }

        return $first === $second
            || (strlen($second) >= self::MIN_MATCH && str_contains($first, $second))
            || (strlen($first) >= self::MIN_MATCH && str_contains($second, $first));
    }
}
