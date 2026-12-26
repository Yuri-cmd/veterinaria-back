<?php

namespace App\Modules\Scheduling\Application;

use App\Modules\Scheduling\Models\AppointmentService;

/** Servicios con los que arranca cada clínica; luego los ajusta a su realidad (duración, preparación, recurso). */
final class DefaultServices
{
    /** @var list<array{0: string, 1: int, 2: int, 3: string|null}> */
    public const ITEMS = [
        ['Consulta general', 30, 5, 'consulting_room'],
        ['Control', 20, 5, 'consulting_room'],
        ['Vacunación', 15, 5, 'consulting_room'],
        ['Desparasitación', 15, 5, 'consulting_room'],
        ['Cirugía', 90, 30, 'operating_room'],
        ['Baño y peluquería', 60, 15, 'grooming_table'],
        ['Ecografía', 30, 10, 'procedure_room'],
    ];

    /** Crea los que falten; no pisa los que la clínica ya ajustó. */
    public function seed(): void
    {
        foreach (self::ITEMS as [$name, $duration, $buffer, $type]) {
            if (! AppointmentService::query()->where('name', $name)->exists()) {
                (new AppointmentService(['name' => $name, 'duration_minutes' => $duration, 'buffer_minutes' => $buffer, 'resource_type' => $type, 'is_active' => true]))->save();
            }
        }
    }
}
