<?php

namespace App\Core\Tenancy\Exceptions;

use LogicException;

/**
 * Se intentó crear o mover un dato fuera de la organización activa. Es un error de programación o un ataque:
 * nunca se debe atrapar para continuar.
 */
final class TenantViolation extends LogicException
{
    public static function missingContext(string $model): self
    {
        return new self("No hay organización activa para crear {$model}. Usa TenantContext::runAs() o asigna organization_id explícitamente.");
    }

    public static function crossOrganization(string $model): self
    {
        return new self("Intento de crear {$model} en una organización distinta a la activa.");
    }
}
