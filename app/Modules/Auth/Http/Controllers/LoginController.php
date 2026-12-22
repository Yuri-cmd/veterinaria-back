<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Core\Audit\SecurityEventLogger;
use App\Modules\Auth\Application\Actions\AttemptLogin;
use App\Modules\Auth\Application\Mfa\MfaPendingLogin;
use App\Modules\Auth\Application\Sessions\SessionRegistry;
use App\Modules\Auth\Domain\Exceptions\AccountLocked;
use App\Modules\Auth\Domain\Exceptions\InvalidCredentials;
use App\Modules\Auth\Http\Requests\LoginRequest;
use App\Modules\Auth\Http\Resources\AuthUserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class LoginController
{
    /**
     * Inicia sesión (SPA con cookie). Antes hay que pedir `GET /sanctum/csrf-cookie`.
     *
     * Todo fallo de credenciales responde igual (422), exista o no la cuenta.
     * Tras varios fallos seguidos responde 429 con `Retry-After`.
     * Si la cuenta tiene verificación en dos pasos, la contraseña correcta no inicia sesión todavía:
     * responde 202 `{mfa_required: true}` y falta `POST /auth/mfa/challenge`.
     *
     * @throws ValidationException
     * @throws HttpException
     */
    public function __invoke(LoginRequest $request, AttemptLogin $attemptLogin, SecurityEventLogger $security, MfaPendingLogin $pending, SessionRegistry $sessions): AuthUserResource|JsonResponse
    {
        try {
            $user = $attemptLogin->handle(
                (string) $request->string('email'),
                (string) $request->string('password'),
                (string) $request->ip(),
            );
        } catch (InvalidCredentials) {
            throw ValidationException::withMessages(['email' => ['Las credenciales no son correctas.']]);
        } catch (AccountLocked $locked) {
            throw new HttpException(429, 'Demasiados intentos.', headers: ['Retry-After' => (string) $locked->secondsRemaining]);
        }

        if ($user->hasMfaEnabled()) {
            $pending->start($request, $user, $request->boolean('remember'));
            $security->record('login_mfa_required', userId: $user->id, organizationId: $user->organization_id);

            return response()->json(['mfa_required' => true], 202);
        }

        Auth::guard('web')->login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        // El dispositivo aparece en "sesiones activas" desde el inicio, no solo tras su primera petición.
        $sessions->touch($request, $user);

        $security->record('login_succeeded', userId: $user->id, organizationId: $user->organization_id, metadata: ['remember' => $request->boolean('remember')]);

        return new AuthUserResource($user);
    }
}
