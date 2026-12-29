<?php

namespace App\Modules\Pharmacy\Domain;

/** Resultado de una toma programada (MAR): administrada, omitida o rechazada por el tutor. */
enum AdministrationStatus: string
{
    case Given = 'given';
    case Omitted = 'omitted';
    case Refused = 'refused';

    public function label(): string
    {
        return match ($this) {
            self::Given => 'Administrada',
            self::Omitted => 'Omitida',
            self::Refused => 'Rechazada',
        };
    }
}
