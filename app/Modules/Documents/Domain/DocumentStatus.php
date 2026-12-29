<?php

namespace App\Modules\Documents\Domain;

use App\Core\States\State;

enum DocumentStatus: string implements State
{
    case Draft = 'draft';
    case Issued = 'issued';
    case Signed = 'signed';
    case Void = 'void';
    case Superseded = 'superseded';

    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Issued],
            self::Issued => [self::Signed, self::Void, self::Superseded],
            self::Signed => [self::Void, self::Superseded],
            self::Void, self::Superseded => [],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Issued => 'Emitido',
            self::Signed => 'Firmado',
            self::Void => 'Anulado',
            self::Superseded => 'Sustituido',
        };
    }
}
