<?php

namespace App\Core\States;

use BackedEnum;

/**
 * Estado de un registro con transiciones explícitas. Se implementa en un enum respaldado:
 * `enum PrescriptionStatus: string implements State { ... }`.
 */
interface State extends BackedEnum
{
    /** @return list<static> */
    public function allowedTransitions(): array;

    /** Nombre en español para mensajes y pantallas. */
    public function label(): string;
}
