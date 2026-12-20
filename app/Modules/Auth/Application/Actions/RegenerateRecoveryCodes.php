<?php

namespace App\Modules\Auth\Application\Actions;

use App\Core\Audit\SecurityEventLogger;
use App\Core\Http\ApiProblem;
use App\Models\User;
use App\Modules\Auth\Application\Mfa\MfaVerifier;
use App\Modules\Auth\Application\Mfa\RecoveryCodes;
use App\Modules\Auth\Domain\Exceptions\InvalidMfaCode;

/**
 * Reemplaza todos los códigos de recuperación por otros nuevos (los anteriores dejan de servir).
 */
final class RegenerateRecoveryCodes
{
    public function __construct(
        private readonly MfaVerifier $verifier,
        private readonly RecoveryCodes $recovery,
        private readonly SecurityEventLogger $security,
    ) {}

    /**
     * @return list<string>
     *
     * @throws ApiProblem
     * @throws InvalidMfaCode
     */
    public function handle(User $user, string $code): array
    {
        if (! $user->hasMfaEnabled()) {
            throw new ApiProblem(409, 'La verificación en dos pasos no está activa.', 'mfa_not_enabled');
        }

        if ($this->verifier->verify($user, $code) === null) {
            throw new InvalidMfaCode;
        }

        $codes = $this->recovery->generate();
        $user->forceFill(['mfa_recovery_codes' => $this->recovery->hashAll($codes)])->save();

        $this->security->record('mfa_recovery_codes_regenerated', userId: $user->id, organizationId: $user->organization_id);

        return $codes;
    }
}
