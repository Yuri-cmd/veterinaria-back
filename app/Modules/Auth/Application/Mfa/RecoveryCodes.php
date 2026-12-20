<?php

namespace App\Modules\Auth\Application\Mfa;

use Illuminate\Support\Str;

/**
 * Códigos de recuperación de un solo uso para quien pierde su autenticador.
 * Se muestran una única vez; en la base solo quedan huellas HMAC (con la clave de la aplicación).
 */
final class RecoveryCodes
{
    public const COUNT = 10;

    /**
     * @return list<string> códigos con la forma "abcde-12345"
     */
    public function generate(): array
    {
        return array_map(
            fn (): string => Str::lower(Str::random(5)).'-'.Str::lower(Str::random(5)),
            range(1, self::COUNT),
        );
    }

    /**
     * @param  list<string>  $codes
     * @return list<string>
     */
    public function hashAll(array $codes): array
    {
        return array_map($this->hash(...), $codes);
    }

    public function hash(string $code): string
    {
        return hash_hmac('sha256', $this->normalize($code), (string) config('app.key'));
    }

    /** Tolera mayúsculas y espacios al escribirlo. */
    public function normalize(string $code): string
    {
        return Str::lower(preg_replace('/\s+/', '', $code) ?? '');
    }

    public function looksLikeRecoveryCode(string $code): bool
    {
        return preg_match('/^[a-z0-9]{5}-?[a-z0-9]{5}$/', $this->normalize($code)) === 1;
    }
}
