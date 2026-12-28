<?php

namespace App\Modules\Pharmacy\Domain;

use App\Core\States\State;

/** Estado de una receta. Emitida es inmutable: se modifica con una versión nueva y se anula con motivo. */
enum PrescriptionStatus: string implements State
{
    case Draft = 'draft';
    case Issued = 'issued';
    case Superseded = 'superseded';
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Issued => 'Emitida',
            self::Superseded => 'Reemplazada',
            self::Void => 'Anulada',
        };
    }

    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [],
            self::Issued => [self::Superseded, self::Void],
            self::Superseded, self::Void => [],
        };
    }
}
