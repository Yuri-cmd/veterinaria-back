<?php

namespace App\Modules\Auth\Application\Actions;

use App\Core\Audit\SecurityEventLogger;
use App\Core\Http\ApiProblem;
use App\Models\User;
use App\Modules\Auth\Application\Mfa\RecoveryCodes;
use App\Modules\Auth\Application\Mfa\TotpService;
use App\Modules\Auth\Domain\Exceptions\InvalidMfaCode;

/**
 * Segundo paso del alta: con un código correcto del autenticador se activa MFA y se entregan los códigos de recuperación.
 */
final class ConfirmMfaSetup
{
    public function __construct(
        private readonly TotpService $totp,
        private readonly RecoveryCodes $recovery,
        private readonly SecurityEventLogger $security,
    ) {}

    /**
     * @return list<string> códigos de recuperación en claro: es la única vez que se muestran
     *
     * @throws ApiProblem
     * @throws InvalidMfaCode
     */
    public function handle(User $user, string $code): array
    {
        if ($user->hasMfaEnabled()) {
            throw new ApiProblem(409, 'La verificación en dos pasos ya está activa.', 'mfa_already_enabled');
        }

        if ($user->mfa_secret === null) {
            throw new ApiProblem(409, 'Primero inicia la configuración de la verificación en dos pasos.', 'mfa_setup_not_started');
        }

        $step = $this->totp->verify($user->mfa_secret, trim($code), null);
        if ($step === null) {
            throw new InvalidMfaCode;
        }

        $codes = $this->recovery->generate();

        $user->forceFill([
            'mfa_enabled_at' => now(),
            'mfa_last_timestep' => $step,
            'mfa_recovery_codes' => $this->recovery->hashAll($codes),
        ])->save();

        $this->security->record('mfa_enabled', userId: $user->id, organizationId: $user->organization_id);

        return $codes;
    }
}
