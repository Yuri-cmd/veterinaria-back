<?php

namespace App\Modules\Patients\Application\Events;

use Carbon\CarbonImmutable;

/**
 * Se emite al confirmar el fallecimiento de un paciente. Agenda, recordatorios y tratamientos lo escuchan para cancelar
 * citas futuras, cerrar seguimientos y suspender avisos (R1).
 */
final readonly class PatientDeceased
{
    public function __construct(
        public string $organizationId,
        public string $patientId,
        public CarbonImmutable $deceasedAt,
    ) {}
}
