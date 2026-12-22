<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Core\Audit\SecurityEventLogger;
use App\Models\User;
use App\Modules\Auth\Application\Mfa\MfaPendingLogin;
use App\Modules\Auth\Application\Mfa\MfaThrottle;
use App\Modules\Auth\Application\Mfa\MfaVerifier;
use App\Modules\Auth\Application\Sessions\SessionRegistry;
use App\Modules\Auth\Http\Requests\MfaCodeRequest;
use App\Modules\Auth\Http\Resources\AuthUserResource;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class MfaChallengeController
{
    /**
     * Segundo paso del inicio de sesión para quien tiene MFA: código del autenticador o de recuperación.
     * Solo funciona justo después de una contraseña correcta (la sesión recuerda ese estado unos minutos).
     *
     * @throws ValidationException
     * @throws HttpException
     */
    public function __invoke(
        MfaCodeRequest $request,
        MfaPendingLogin $pending,
        MfaVerifier $verifier,
        MfaThrottle $throttle,
        SecurityEventLogger $security,
        SessionRegistry $sessions,
    ): AuthUserResource {
        $state = $pending->get($request);
        $user = $state === null ? null : User::query()->find($state['user_id']);

        if ($state === null || $user === null || ! $user->isActive() || ! $user->hasMfaEnabled()) {
            $pending->forget($request);

            throw ValidationException::withMessages(['code' => ['La verificación venció. Inicia sesión de nuevo.']]);
        }

        $locked = $throttle->secondsLocked($user->id);
        if ($locked > 0) {
            throw new HttpException(429, 'Demasiados intentos.', headers: ['Retry-After' => (string) $locked]);
        }

        $method = $verifier->verify($user, (string) $request->string('code'));

        if ($method === null) {
            $throttle->hit($user->id);
            $security->record('mfa_challenge_failed', SecurityEventLogger::WARNING, $user->id, $user->organization_id);

            throw ValidationException::withMessages(['code' => ['El código no es correcto.']]);
        }

        $throttle->clear($user->id);
        $pending->forget($request);

        Auth::guard('web')->login($user, $state['remember']);
        $request->session()->regenerate();
        $sessions->touch($request, $user);

        $security->record('login_succeeded', userId: $user->id, organizationId: $user->organization_id, metadata: ['remember' => $state['remember'], 'mfa' => $method]);

        if ($method === MfaVerifier::RECOVERY) {
            $security->record('mfa_recovery_used', SecurityEventLogger::WARNING, $user->id, $user->organization_id, ['remaining' => $verifier->remainingRecoveryCodes($user)]);
        }

        return new AuthUserResource($user);
    }
}
