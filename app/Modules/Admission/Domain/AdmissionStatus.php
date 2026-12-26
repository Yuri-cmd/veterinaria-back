<?php

namespace App\Modules\Admission\Domain;

use App\Core\States\State;

/** Estados de una admisión (§7). Las transiciones permitidas están aquí y nada más las cambia. */
enum AdmissionStatus: string implements State
{
    case Waiting = 'waiting';
    case InTriage = 'in_triage';
    case WaitingCare = 'waiting_care';
    case InCare = 'in_care';
    case Done = 'done';
    case Cancelled = 'cancelled';

    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Waiting => [self::InTriage, self::WaitingCare, self::InCare, self::Cancelled],
            self::InTriage => [self::WaitingCare, self::InCare, self::Cancelled],
            self::WaitingCare => [self::InCare, self::Done, self::Cancelled],
            self::InCare => [self::Done],
            self::Done, self::Cancelled => [],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Waiting => 'En espera',
            self::InTriage => 'En triaje',
            self::WaitingCare => 'Esperando atención',
            self::InCare => 'En atención',
            self::Done => 'Finalizada',
            self::Cancelled => 'Cancelada',
        };
    }

    public function isFinal(): bool
    {
        return $this === self::Done || $this === self::Cancelled;
    }

    /** @return list<string> */
    public static function active(): array
    {
        return [self::Waiting->value, self::InTriage->value, self::WaitingCare->value, self::InCare->value];
    }
}
