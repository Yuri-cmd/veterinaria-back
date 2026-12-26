<?php

namespace App\Modules\Admission\Domain;

/** Clasificación de prioridad bajo el protocolo de la clínica. El número más bajo se atiende primero. */
enum AdmissionPriority: string
{
    case Critical = 'critical';
    case Emergency = 'emergency';
    case Urgent = 'urgent';
    case Priority = 'priority';
    case Scheduled = 'scheduled';

    public function label(): string
    {
        return match ($this) {
            self::Critical => 'Crítico',
            self::Emergency => 'Emergencia',
            self::Urgent => 'Urgente',
            self::Priority => 'Prioritario',
            self::Scheduled => 'Programado',
        };
    }

    public function rank(): int
    {
        return match ($this) {
            self::Critical => 1,
            self::Emergency => 2,
            self::Urgent => 3,
            self::Priority => 4,
            self::Scheduled => 5,
        };
    }
}
