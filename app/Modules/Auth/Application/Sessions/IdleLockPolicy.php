<?php

namespace App\Modules\Auth\Application\Sessions;

use App\Models\User;

/**
 * Minutos de inactividad tras los que se bloquea la pantalla de un usuario: el valor de su organización o, si no
 * hay (personal de plataforma), el de `auth.idle_lock_minutes`. 0 = nunca.
 */
final class IdleLockPolicy
{
    public const MAX_MINUTES = 480;

    public function minutesFor(User $user): int
    {
        $default = (int) config('auth.idle_lock_minutes', 15);
        $minutes = $user->organization?->idleLockMinutes() ?? $default;

        return max(0, min(self::MAX_MINUTES, $minutes));
    }
}
