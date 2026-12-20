<?php

namespace App\Modules\Auth\Application\Mfa;

use PragmaRX\Google2FA\Google2FA;

/**
 * TOTP (RFC 6238) compatible con Google Authenticator, Microsoft Authenticator, Authy, etc.
 */
final class TotpService
{
    private readonly Google2FA $google2fa;

    public function __construct()
    {
        $this->google2fa = new Google2FA;
    }

    public function newSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    /** Dirección `otpauth://` que el frontend convierte en QR. */
    public function uri(string $email, string $secret): string
    {
        return $this->google2fa->getQRCodeUrl((string) config('auth.mfa_issuer'), $email, $secret);
    }

    /**
     * Devuelve el intervalo de tiempo del código si es válido y posterior al último aceptado; si no, null.
     * Aceptar solo intervalos nuevos impide reutilizar un código ya visto (reproducción).
     */
    public function verify(string $secret, string $code, ?int $lastTimestep): ?int
    {
        $result = $this->google2fa->verifyKeyNewer($secret, $code, $lastTimestep ?? 0, 1);

        return is_int($result) ? $result : null;
    }

    /**
     * Código del intervalo actual (+ `$stepOffset` intervalos de 30 s). Solo para pruebas y diagnóstico local:
     * en producción el código lo genera el autenticador del usuario.
     */
    public function codeAt(string $secret, int $stepOffset = 0): string
    {
        return $this->google2fa->oathTotp($secret, $this->google2fa->getTimestamp() + $stepOffset);
    }
}
