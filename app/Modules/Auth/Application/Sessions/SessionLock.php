<?php

namespace App\Modules\Auth\Application\Sessions;

use Illuminate\Contracts\Session\Session;

/**
 * Estado de bloqueo de la pantalla, guardado en la propia sesión (Redis): lo decide el servidor, no el navegador.
 */
final class SessionLock
{
    private const LOCKED_AT = 'vms.locked_at';

    private const LAST_ACTIVITY = 'vms.last_activity';

    public function isLocked(Session $session): bool
    {
        return $session->has(self::LOCKED_AT);
    }

    public function lock(Session $session): void
    {
        $session->put(self::LOCKED_AT, now()->getTimestamp());
    }

    public function unlock(Session $session): void
    {
        $session->forget(self::LOCKED_AT);
        $this->touch($session);
    }

    /**
     * Sesión nueva (inicio de sesión): sin bloqueo y con la actividad en este instante, aunque el almacén
     * conserve datos de una sesión anterior.
     */
    public function reset(Session $session): void
    {
        $this->unlock($session);
    }

    public function touch(Session $session): void
    {
        $session->put(self::LAST_ACTIVITY, now()->getTimestamp());
    }

    /**
     * Segundos desde la última actividad, o null si aún no hay registro.
     */
    public function idleSeconds(Session $session): ?int
    {
        $last = $session->get(self::LAST_ACTIVITY);

        return is_int($last) ? max(0, now()->getTimestamp() - $last) : null;
    }
}
