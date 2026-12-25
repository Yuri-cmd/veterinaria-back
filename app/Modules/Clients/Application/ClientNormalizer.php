<?php

namespace App\Modules\Clients\Application;

use Illuminate\Support\Str;

/**
 * Normalización de los datos de un cliente (R9): lo que se guarda y lo que se compara no depende de tildes,
 * mayúsculas, espacios ni del formato con que se escribió un teléfono.
 */
final class ClientNormalizer
{
    /** Minúsculas, sin tildes y solo letras, números y espacios simples. */
    public static function text(string $value): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($value))));
    }

    /** Palabras del nombre, ordenadas: «Pérez, José» y «Jose Perez» dan la misma clave. */
    public static function nameKey(string $name): string
    {
        $words = array_values(array_filter(explode(' ', self::text($name))));
        sort($words);

        return implode(' ', $words);
    }

    /** Documento sin espacios, puntos ni guiones y en mayúsculas. */
    public static function document(string $value): string
    {
        return Str::upper((string) preg_replace('/[\s.\-]/', '', $value));
    }

    public static function email(string $value): string
    {
        return Str::lower(trim($value));
    }

    /**
     * Teléfono en E.164 (+51...). Acepta celulares de 9 dígitos, fijos con código de ciudad (014445566),
     * el prefijo 51 o 0051 y números internacionales con «+». Devuelve null si no parece un teléfono.
     */
    public static function phone(string $value): ?string
    {
        $raw = trim($value);
        $digits = (string) preg_replace('/\D/', '', $raw);
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($raw, '+')) {
            return strlen($digits) >= 8 && strlen($digits) <= 15 ? '+'.$digits : null;
        }
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);

            return strlen($digits) >= 8 && strlen($digits) <= 15 ? '+'.$digits : null;
        }
        if (strlen($digits) === 9 && $digits[0] === '9') {
            return '+51'.$digits;
        }
        if (strlen($digits) === 11 && str_starts_with($digits, '51')) {
            return '+'.$digits;
        }
        if ((strlen($digits) === 8 || strlen($digits) === 9) && $digits[0] === '0') {
            return '+51'.substr($digits, 1);
        }

        return null;
    }

    /**
     * Texto en el que se busca: nombre, nombre comercial, documento, teléfonos (con y sin +51) y correos.
     *
     * @param  list<string>  $phones  E.164
     * @param  list<string>  $emails
     */
    public static function searchText(string $fullName, ?string $tradeName, string $document, array $phones, array $emails): string
    {
        $parts = [self::text($fullName), self::text($tradeName ?? ''), Str::lower($document)];
        foreach ($phones as $phone) {
            $digits = ltrim($phone, '+');
            $parts[] = $digits;
            $parts[] = str_starts_with($digits, '51') ? substr($digits, 2) : $digits;
        }
        foreach ($emails as $email) {
            $parts[] = self::text($email);
        }

        return trim((string) preg_replace('/\s+/', ' ', implode(' ', array_filter($parts))));
    }
}
