<?php

namespace App\Modules\Auth\Domain\Exceptions;

use RuntimeException;

/**
 * Demasiados intentos fallidos: el acceso queda bloqueado temporalmente (bloqueo progresivo).
 */
final class AccountLocked extends RuntimeException
{
    public function __construct(public readonly int $secondsRemaining)
    {
        parent::__construct('Demasiados intentos de inicio de sesión.');
    }
}
