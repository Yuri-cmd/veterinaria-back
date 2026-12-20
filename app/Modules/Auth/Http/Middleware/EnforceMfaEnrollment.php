<?php

namespace App\Modules\Auth\Http\Middleware;

use App\Core\Http\ApiProblem;
use App\Models\User;
use App\Modules\Auth\Application\Mfa\MfaPolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Con la exigencia de MFA encendida (AUTH_MFA_ENFORCED), quien tiene un rol sensible y aún no la activó
 * solo puede usar /auth/* (ver su sesión, configurar MFA, cerrar sesión) hasta que la active.
 */
final class EnforceMfaEnrollment
{
    public function __construct(private readonly MfaPolicy $policy) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->policy->isEnforced() || $request->is('api/v1/auth/*')) {
            return $next($request);
        }

        $user = $request->user();

        if ($user instanceof User && $this->policy->mustEnrollNow($user)) {
            throw new ApiProblem(403, 'Debes activar la verificación en dos pasos para continuar.', 'mfa_enrollment_required', 'Verificación en dos pasos requerida');
        }

        return $next($request);
    }
}
