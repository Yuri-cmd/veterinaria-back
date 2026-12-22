<?php

namespace App\Modules\Auth\Application\Actions;

use App\Core\Audit\SecurityEventLogger;
use App\Models\User;
use App\Modules\Auth\Application\Pin\PinThrottle;
use App\Modules\Auth\Application\Sessions\SessionLock;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Desbloquea la pantalla de una sesión ya iniciada, con el PIN o con la contraseña de su dueño.
 * El PIN tiene su propio límite de intentos; la contraseña se limita por la ruta.
 */
final class UnlockSession
{
    public function __construct(
        private readonly SessionLock $lock,
        private readonly PinThrottle $throttle,
        private readonly SecurityEventLogger $security,
    ) {}

    /**
     * @return 'pin'|'password' el método con el que se desbloqueó
     *
     * @throws ValidationException
     * @throws HttpException
     */
    public function handle(User $user, Session $session, ?string $pin, ?string $password): string
    {
        $method = $pin !== null && $pin !== '' ? 'pin' : 'password';

        if ($method === 'pin') {
            $this->verifyPin($user, (string) $pin);
        } else {
            $this->verifyPassword($user, (string) $password);
        }

        $this->lock->unlock($session);
        $this->security->record('session_unlocked', userId: $user->id, organizationId: $user->organization_id, metadata: ['method' => $method]);

        return $method;
    }

    private function verifyPin(User $user, string $pin): void
    {
        if (! $user->hasPin()) {
            throw ValidationException::withMessages(['pin' => ['No tienes un PIN configurado. Usa tu contraseña.']]);
        }

        $locked = $this->throttle->secondsLocked($user->id);

        if ($locked > 0) {
            throw new HttpException(429, 'Demasiados intentos con el PIN.', headers: ['Retry-After' => (string) $locked]);
        }

        if (! Hash::check($pin, (string) $user->getAttribute('pin_hash'))) {
            $nowLocked = $this->throttle->hit($user->id);
            $this->security->record('unlock_failed', SecurityEventLogger::WARNING, $user->id, $user->organization_id, ['method' => 'pin']);

            if ($nowLocked) {
                $this->security->record('pin_locked', SecurityEventLogger::WARNING, $user->id, $user->organization_id);
            }

            throw ValidationException::withMessages(['pin' => ['El PIN no es correcto.']]);
        }

        $this->throttle->clear($user->id);
    }

    private function verifyPassword(User $user, string $password): void
    {
        if (! Hash::check($password, $user->password)) {
            $this->security->record('unlock_failed', SecurityEventLogger::WARNING, $user->id, $user->organization_id, ['method' => 'password']);

            throw ValidationException::withMessages(['password' => ['La contraseña no es correcta.']]);
        }
    }
}
