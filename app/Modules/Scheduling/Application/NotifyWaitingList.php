<?php

namespace App\Modules\Scheduling\Application;

use App\Core\Tasks\Assignee;
use App\Core\Tasks\TaskPriority;
use App\Core\Tasks\Tasks;
use App\Modules\Scheduling\Models\Appointment;
use App\Modules\Scheduling\Models\WaitingListEntry;
use Carbon\CarbonImmutable;

/**
 * Al cancelar una cita futura se libera un horario: si alguien en la lista de espera lo podría tomar (mismo servicio,
 * mismo profesional o cualquiera, y la fecha dentro de lo que pidió), se abre una tarea para recepción.
 */
final class NotifyWaitingList
{
    public function __construct(private readonly Tasks $tasks, private readonly ClinicTime $clock) {}

    public function handle(Appointment $appointment): void
    {
        if ($appointment->starts_at < CarbonImmutable::now()) {
            return;
        }
        $date = $this->clock->local($appointment->starts_at)->toDateString();

        $matches = WaitingListEntry::query()->where('branch_id', $appointment->branch_id)->where('status', 'waiting')
            ->where('service_id', $appointment->service_id)
            ->where(fn ($q) => $q->whereNull('staff_id')->orWhere('staff_id', $appointment->staff_id))
            ->where('preferred_from', '<=', $date)
            ->where(fn ($q) => $q->whereNull('preferred_to')->orWhere('preferred_to', '>=', $date))
            ->count();
        if ($matches === 0) {
            return;
        }

        $service = $appointment->service->name;
        $this->tasks->open(
            'scheduling.waitlist',
            sprintf('Se liberó un horario de %s: %d %s en lista de espera', $service, $matches, $matches === 1 ? 'persona' : 'personas'),
            Assignee::role('receptionist'),
            priority: TaskPriority::High,
            description: "Se canceló una cita de {$service} para el {$date} a las {$this->clock->local($appointment->starts_at)->format('H:i')}. Revisa la lista de espera de la agenda y ofrece ese horario.",
            branchId: $appointment->branch_id,
            dedupeKey: "waitlist:{$appointment->id}",
        );
    }
}
