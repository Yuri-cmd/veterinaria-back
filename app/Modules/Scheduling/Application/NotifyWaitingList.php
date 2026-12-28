<?php

namespace App\Modules\Scheduling\Application;

use App\Core\Tasks\Assignee;
use App\Core\Tasks\TaskPriority;
use App\Core\Tasks\Tasks;
use App\Modules\Scheduling\Models\Appointment;
use Carbon\CarbonImmutable;

/**
 * Al cancelar una cita futura se libera un horario: si alguien en la lista de espera lo podría tomar (mismo servicio,
 * mismo profesional o cualquiera, y la fecha dentro de lo que pidió), se abre una tarea para recepción.
 */
final class NotifyWaitingList
{
    public function __construct(private readonly Tasks $tasks, private readonly ClinicTime $clock, private readonly WaitingListMatcher $matcher) {}

    public function handle(Appointment $appointment): void
    {
        if ($appointment->starts_at < CarbonImmutable::now()) {
            return;
        }
        $date = $this->clock->local($appointment->starts_at)->toDateString();

        $matches = $this->matcher->forAppointment($appointment)->count();
        if ($matches === 0) {
            return;
        }

        $service = $appointment->service->name;
        $this->tasks->open(
            'scheduling.waitlist',
            sprintf('Se liberó un horario de %s: %d %s en lista de espera', $service, $matches, $matches === 1 ? 'persona' : 'personas'),
            Assignee::role('receptionist'),
            $appointment,
            priority: TaskPriority::High,
            description: "Se canceló una cita de {$service} para el {$date} a las {$this->clock->local($appointment->starts_at)->format('H:i')}. Desde la tarea puedes ofrecer ese horario a quien espera.",
            branchId: $appointment->branch_id,
            dedupeKey: "waitlist:{$appointment->id}",
        );
    }
}
