<?php

namespace App\Modules\Clinical\Domain;

/** Tipo de atención. Define qué formulario se usa y, más adelante, qué plantillas se ofrecen. */
enum EncounterKind: string
{
    case General = 'general';
    case FollowUp = 'follow_up';
    case Emergency = 'emergency';
    case Preventive = 'preventive';
    case Specialty = 'specialty';

    public function label(): string
    {
        return match ($this) {
            self::General => 'Consulta general',
            self::FollowUp => 'Control',
            self::Emergency => 'Emergencia',
            self::Preventive => 'Medicina preventiva',
            self::Specialty => 'Especialidad',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
