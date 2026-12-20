<?php

namespace App\Modules\Auth\Application\Actions;

use App\Core\Audit\SecurityEventLogger;
use App\Core\Http\ApiProblem;
use App\Models\User;
use App\Modules\Auth\Application\Mfa\TotpService;

/**
 * Primer paso del alta de MFA: genera un secreto nuevo, todavía sin activar. Repetirlo reemplaza el pendiente.
 */
final class BeginMfaSetup
{
    public function __construct(
        private readonly TotpService $totp,
        private readonly SecurityEventLogger $security,
    ) {}

    /**
     * @return array{secret: string, otpauth_uri: string}
     *
     * @throws ApiProblem si ya tiene MFA activa
     */
    public function handle(User $user): array
    {
        if ($user->hasMfaEnabled()) {
            throw new ApiProblem(409, 'La verificación en dos pasos ya está activa. Desactívala antes de configurarla de nuevo.', 'mfa_already_enabled');
        }

        $secret = $this->totp->newSecret();

        $user->forceFill([
            'mfa_secret' => $secret,
            'mfa_enabled_at' => null,
            'mfa_recovery_codes' => null,
            'mfa_last_timestep' => null,
        ])->save();

        $this->security->record('mfa_setup_started', userId: $user->id, organizationId: $user->organization_id);

        return ['secret' => $secret, 'otpauth_uri' => $this->totp->uri($user->email, $secret)];
    }
}
