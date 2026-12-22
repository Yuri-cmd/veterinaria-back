<?php

namespace App\Modules\Auth\Http\Middleware;

use App\Core\Audit\SecurityEventLogger;
use App\Core\Http\ApiProblem;
use App\Models\User;
use App\Modules\Auth\Application\Sessions\IdleLockPolicy;
use App\Modules\Auth\Application\Sessions\SessionLock;
use App\Modules\Auth\Application\Sessions\SessionRegistry;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gestión de la sesión del usuario en cada petición con sesión (R13):
 *  - la registra para poder listarla y revocarla;
 *  - bloquea la pantalla tras la inactividad configurada;
 *  - con la sesión bloqueada solo deja ver la sesión, desbloquearla o cerrarla (el resto responde 423).
 * Consultar /auth/me no cuenta como actividad: así un navegador que solo la consulta no la mantiene viva.
 */
final class ManageSession
{
    /** Rutas que no cuentan como actividad del usuario. */
    private const PASSIVE = ['api/v1/auth/me'];

    /**
     * Rutas que siguen disponibles con la sesión bloqueada: ver la sesión, desbloquear o salir, y las de acceso
     * (quien llega a una pantalla bloqueada por otra persona debe poder iniciar sesión con su cuenta).
     */
    private const ALLOWED_WHEN_LOCKED = [
        'api/v1/auth/me', 'api/v1/auth/logout', 'api/v1/auth/lock', 'api/v1/auth/unlock',
        'api/v1/auth/login', 'api/v1/auth/mfa/challenge', 'api/v1/auth/forgot-password', 'api/v1/auth/reset-password',
    ];

    public function __construct(
        private readonly SessionLock $lock,
        private readonly SessionRegistry $registry,
        private readonly IdleLockPolicy $policy,
        private readonly SecurityEventLogger $security,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->hasSession() ? $request->user() : null;

        if (! $user instanceof User) {
            return $next($request);
        }

        $session = $request->session();
        $idleMinutes = $this->policy->minutesFor($user);
        $idleSeconds = $this->lock->idleSeconds($session);

        if (! $this->lock->isLocked($session) && $idleMinutes > 0 && $idleSeconds !== null && $idleSeconds > $idleMinutes * 60) {
            $this->lock->lock($session);
            $this->security->record('session_locked', userId: $user->id, organizationId: $user->organization_id, metadata: ['reason' => 'idle']);
        }

        if ($this->lock->isLocked($session) && ! $request->is(...self::ALLOWED_WHEN_LOCKED)) {
            throw new ApiProblem(423, 'La sesión está bloqueada. Desbloquéala para continuar.', 'session_locked', 'Sesión bloqueada');
        }

        if (! $this->lock->isLocked($session) && ! $request->is(...self::PASSIVE)) {
            $this->lock->touch($session);
        }

        $this->registry->touch($request, $user);

        return $next($request);
    }
}
