<?php

namespace App\Modules\Privacy\Domain;

use App\Core\States\State;

/** Estados de una solicitud de datos personales: recibida, en revisión y su cierre (atendida, rechazada o retirada). */
enum PrivacyRequestStatus: string implements State
{
    case Received = 'received';
    case InReview = 'in_review';
    case Fulfilled = 'fulfilled';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';

    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Received => [self::InReview, self::Fulfilled, self::Rejected, self::Withdrawn],
            self::InReview => [self::Fulfilled, self::Rejected, self::Withdrawn],
            self::Fulfilled, self::Rejected, self::Withdrawn => [],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Recibida',
            self::InReview => 'En revisión',
            self::Fulfilled => 'Atendida',
            self::Rejected => 'Rechazada',
            self::Withdrawn => 'Retirada',
        };
    }

    public function isOpen(): bool
    {
        return $this === self::Received || $this === self::InReview;
    }

    /** Cerrar con atendida o rechazada exige dejar por escrito qué se hizo o por qué no. */
    public function needsResolution(): bool
    {
        return $this === self::Fulfilled || $this === self::Rejected;
    }

    /** @return list<string> */
    public static function openValues(): array
    {
        return [self::Received->value, self::InReview->value];
    }
}
