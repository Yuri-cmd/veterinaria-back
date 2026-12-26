<?php

namespace App\Modules\Scheduling\Domain;

use App\Core\States\State;

/** Estados de una cita (§2 y §6). Las transiciones permitidas están aquí y nada más las cambia. */
enum AppointmentStatus: string implements State
{
    case Requested = 'requested';
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Waiting = 'waiting';
    case InService = 'in_service';
    case Done = 'done';
    case Cancelled = 'cancelled';
    case Rescheduled = 'rescheduled';
    case NoShow = 'no_show';

    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Requested => [self::Pending, self::Confirmed, self::Cancelled, self::Rescheduled],
            self::Pending => [self::Confirmed, self::Cancelled, self::Rescheduled, self::NoShow],
            self::Confirmed => [self::Waiting, self::Cancelled, self::Rescheduled, self::NoShow],
            self::Waiting => [self::InService, self::Cancelled, self::NoShow],
            self::InService => [self::Done],
            self::Done, self::Cancelled, self::Rescheduled, self::NoShow => [],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Solicitada',
            self::Pending => 'Por confirmar',
            self::Confirmed => 'Confirmada',
            self::Waiting => 'En espera',
            self::InService => 'En atención',
            self::Done => 'Atendida',
            self::Cancelled => 'Cancelada',
            self::Rescheduled => 'Reprogramada',
            self::NoShow => 'Inasistencia',
        };
    }

    /** ¿Ocupa al profesional y al recurso en el calendario? */
    public function blocksCalendar(): bool
    {
        return in_array($this, [self::Requested, self::Pending, self::Confirmed, self::Waiting, self::InService], true);
    }

    /** @return list<string> */
    public static function blocking(): array
    {
        return array_map(fn (self $status): string => $status->value, array_filter(self::cases(), fn (self $status): bool => $status->blocksCalendar()));
    }

    /** Estados que exigen un motivo registrado (cancelar o marcar inasistencia). */
    public function requiresReason(): bool
    {
        return in_array($this, [self::Cancelled, self::NoShow, self::Rescheduled], true);
    }
}
