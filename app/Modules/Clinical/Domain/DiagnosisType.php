<?php

namespace App\Modules\Clinical\Domain;

/** Certeza con la que se anota un diagnóstico en una consulta. Solo el confirmado pasa a los problemas del paciente. */
enum DiagnosisType: string
{
    case Presumptive = 'presumptive';
    case Differential = 'differential';
    case Confirmed = 'confirmed';

    public function label(): string
    {
        return match ($this) {
            self::Presumptive => 'Presuntivo',
            self::Differential => 'Diferencial',
            self::Confirmed => 'Confirmado',
        };
    }
}
