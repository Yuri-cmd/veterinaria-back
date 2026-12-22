<?php

namespace Tests\Support;

use App\Core\States\State;

enum TestDocumentStatus: string implements State
{
    case Draft = 'draft';
    case Signed = 'signed';
    case Annulled = 'annulled';

    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Signed, self::Annulled],
            self::Signed => [self::Annulled],
            self::Annulled => [],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Signed => 'Firmado',
            self::Annulled => 'Anulado',
        };
    }
}
