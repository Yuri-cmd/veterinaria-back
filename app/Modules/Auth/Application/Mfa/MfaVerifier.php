<?php

namespace App\Modules\Auth\Application\Mfa;

use App\Models\User;

/**
 * Valida el segundo factor de un usuario: código TOTP de 6 dígitos o, si no, un código de recuperación.
 * Al aceptar uno deja constancia para que no se pueda reutilizar.
 */
final class MfaVerifier
{
    public const TOTP = 'totp';

    public const RECOVERY = 'recovery';

    public function __construct(
        private readonly TotpService $totp,
        private readonly RecoveryCodes $recovery,
    ) {}

    /**
     * @return self::TOTP|self::RECOVERY|null el método con que se verificó, o null si el código no es válido
     */
    public function verify(User $user, string $code): ?string
    {
        $code = trim($code);

        if (preg_match('/^\d{6}$/', $code) === 1) {
            $secret = $user->mfa_secret;
            $step = $secret === null ? null : $this->totp->verify($secret, $code, $user->mfa_last_timestep === null ? null : (int) $user->mfa_last_timestep);

            if ($step === null) {
                return null;
            }

            $user->forceFill(['mfa_last_timestep' => $step])->save();

            return self::TOTP;
        }

        return $this->recovery->looksLikeRecoveryCode($code) && $this->consumeRecovery($user, $code) ? self::RECOVERY : null;
    }

    public function remainingRecoveryCodes(User $user): int
    {
        return count($user->mfaRecoveryCodeHashes());
    }

    private function consumeRecovery(User $user, string $code): bool
    {
        $hash = $this->recovery->hash($code);
        $stored = $user->mfaRecoveryCodeHashes();

        foreach ($stored as $index => $candidate) {
            if (hash_equals($candidate, $hash)) {
                unset($stored[$index]);
                $user->forceFill(['mfa_recovery_codes' => array_values($stored)])->save();

                return true;
            }
        }

        return false;
    }
}
