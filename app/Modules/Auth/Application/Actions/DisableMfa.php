<?php

namespace App\Modules\Auth\Application\Actions;

use App\Core\Audit\SecurityEventLogger;
use App\Core\Http\ApiProblem;
use App\Models\User;
use App\Modules\Auth\Application\Mfa\MfaPolicy;
use App\Modules\Auth\Application\Mfa\MfaVerifier;
use App\Modules\Auth\Domain\Exceptions\InvalidMfaCode;

/**
 * Desactiva MFA con un código vigente. Quien la tiene exigida por su rol no puede quitarla.
 */
final class DisableMfa
{
    public function __construct(
        private readonly MfaVerifier $verifier,
        private readonly MfaPolicy $policy,
        private readonly SecurityEventLogger $security,
    ) {}

    /**
     * @throws ApiProblem
     * @throws InvalidMfaCode
     */
    public function handle(User $user, string $code): void
    {
        if (! $user->hasMfaEnabled()) {
            throw new ApiProblem(409, 'La verificación en dos pasos no está activa.', 'mfa_not_enabled');
        }

        if ($this->policy->isEnforced() && $this->policy->isRequired($user)) {
            throw new ApiProblem(403, 'Tu rol exige la verificación en dos pasos; no se puede desactivar.', 'mfa_required_for_role');
        }

        if ($this->verifier->verify($user, $code) === null) {
            throw new InvalidMfaCode;
        }

        $user->forceFill([
            'mfa_secret' => null,
            'mfa_enabled_at' => null,
            'mfa_recovery_codes' => null,
            'mfa_last_timestep' => null,
        ])->save();

        $this->security->record('mfa_disabled', SecurityEventLogger::WARNING, $user->id, $user->organization_id);
    }
}
