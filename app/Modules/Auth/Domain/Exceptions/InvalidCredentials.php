<?php

namespace App\Modules\Auth\Domain\Exceptions;

use RuntimeException;

/**
 * Credenciales rechazadas. Es la misma excepción para usuario inexistente, contraseña errónea
 * y usuario suspendido: así nadie puede deducir qué cuentas existen (C22).
 */
final class InvalidCredentials extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Credenciales inválidas.');
    }
}
