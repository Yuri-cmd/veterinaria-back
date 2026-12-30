<?php

namespace App\Modules\Clinical\Domain;

/** Tipos de campo adicional y qué respuesta admite cada uno. */
final class FormField
{
    public const TEXT = 'text';

    public const NUMBER = 'number';

    public const CHOICE = 'choice';

    public const YES_NO = 'yesno';

    public const TYPES = [self::TEXT, self::NUMBER, self::CHOICE, self::YES_NO];

    /**
     * Devuelve la respuesta tal como se guarda, o null si no vale para ese tipo.
     *
     * @param  list<string>  $options
     */
    public static function normalize(string $type, string $value, array $options): ?string
    {
        if ($type === self::NUMBER) {
            $number = str_replace(',', '.', $value);

            return preg_match('/^-?\d{1,9}(\.\d{1,4})?$/', $number) === 1 ? $number : null;
        }
        if ($type === self::CHOICE) {
            return in_array($value, $options, true) ? $value : null;
        }
        if ($type === self::YES_NO) {
            return in_array($value, ['yes', 'no'], true) ? $value : null;
        }

        return $value;
    }
}
