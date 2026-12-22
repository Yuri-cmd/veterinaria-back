<?php

namespace App\Modules\Auth\Application\Listeners;

use App\Modules\Auth\Application\Sessions\SessionLock;
use Illuminate\Auth\Events\Login;

/**
 * Al iniciar sesión la sesión empieza sin bloqueo y con la actividad en este instante. Sin esto, quien inicia
 * sesión sobre una pantalla bloqueada por otra persona heredaría el bloqueo.
 */
final class ResetSessionLockOnLogin
{
    public function __construct(private readonly SessionLock $lock) {}

    public function handle(Login $event): void
    {
        if (request()->hasSession()) {
            $this->lock->reset(request()->session());
        }
    }
}
