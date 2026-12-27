<?php

namespace App\Modules\Scheduling\Domain;

use App\Core\States\State;

/** Estados de una solicitud en lista de espera: espera, se convirtió en cita o se retiró. */
enum WaitingListStatus: string implements State
{
    case Waiting = 'waiting';
    case Booked = 'booked';
    case Cancelled = 'cancelled';

    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Waiting => [self::Booked, self::Cancelled],
            self::Booked, self::Cancelled => [],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Waiting => 'En espera',
            self::Booked => 'Agendada',
            self::Cancelled => 'Retirada',
        };
    }
}
