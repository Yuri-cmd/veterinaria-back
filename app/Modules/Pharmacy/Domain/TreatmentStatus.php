<?php

namespace App\Modules\Pharmacy\Domain;

use App\Core\States\State;

/** Estado de un plan de tratamiento. «Modificado» no es un estado: cada cambio queda en su historial. */
enum TreatmentStatus: string implements State
{
    case Pending = 'pending';
    case InProgress = 'in_progress';
    case Finished = 'finished';
    case Suspended = 'suspended';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendiente',
            self::InProgress => 'En curso',
            self::Finished => 'Finalizado',
            self::Suspended => 'Suspendido',
            self::Cancelled => 'Cancelado',
        };
    }

    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::InProgress, self::Cancelled],
            self::InProgress => [self::Finished, self::Suspended],
            self::Suspended => [self::InProgress, self::Cancelled],
            self::Finished, self::Cancelled => [],
        };
    }

    public function needsReason(): bool
    {
        return $this === self::Suspended || $this === self::Cancelled;
    }

    public function isOpen(): bool
    {
        return $this->allowedTransitions() !== [];
    }
}
