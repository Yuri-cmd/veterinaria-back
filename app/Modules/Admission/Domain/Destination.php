<?php

namespace App\Modules\Admission\Domain;

/** A dónde va el paciente después de la admisión. Quién lo decide y cuándo queda registrado. */
enum Destination: string
{
    case Wait = 'wait';
    case Consult = 'consult';
    case Emergency = 'emergency';
    case Hospitalization = 'hospitalization';
    case Referral = 'referral';

    public function label(): string
    {
        return match ($this) {
            self::Wait => 'Espera',
            self::Consult => 'Consulta',
            self::Emergency => 'Emergencia',
            self::Hospitalization => 'Hospitalización',
            self::Referral => 'Derivación',
        };
    }

    /** Los destinos que terminan la admisión sin pasar por la consulta de esta sede. */
    public function endsAdmission(): bool
    {
        return $this === self::Hospitalization || $this === self::Referral;
    }
}
