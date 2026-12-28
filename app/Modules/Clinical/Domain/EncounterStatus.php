<?php

namespace App\Modules\Clinical\Domain;

use App\Core\States\State;

/** Estados de una consulta. Cerrada es definitiva: se corrige con adendas, no editando. */
enum EncounterStatus: string implements State
{
    case Draft = 'draft';
    case Closed = 'closed';

    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Closed],
            self::Closed => [],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'En curso',
            self::Closed => 'Cerrada',
        };
    }
}
