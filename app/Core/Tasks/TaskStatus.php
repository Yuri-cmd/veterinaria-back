<?php

namespace App\Core\Tasks;

use App\Core\States\State;

enum TaskStatus: string implements State
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case Done = 'done';
    case Cancelled = 'cancelled';

    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Open => [self::InProgress, self::Done, self::Cancelled],
            self::InProgress => [self::Open, self::Done, self::Cancelled],
            self::Done, self::Cancelled => [],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Pendiente',
            self::InProgress => 'En curso',
            self::Done => 'Hecha',
            self::Cancelled => 'Cancelada',
        };
    }

    public function isPending(): bool
    {
        return $this === self::Open || $this === self::InProgress;
    }

    /** @return list<string> */
    public static function pendingValues(): array
    {
        return [self::Open->value, self::InProgress->value];
    }
}
