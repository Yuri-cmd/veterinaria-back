<?php

namespace App\Modules\Scheduling\Application;

use App\Core\Tasks\Assignee;
use App\Core\Tasks\TaskPriority;
use App\Core\Tasks\Tasks;
use App\Core\Tenancy\TenantContext;
use App\Modules\Scheduling\Domain\AppointmentStatus;
use App\Modules\Scheduling\Models\Appointment;
use App\Modules\Staff\Application\Events\StaffAbsenceRegistered;
use App\Modules\Staff\Models\Staff;

/**
 * Una ausencia no cancela citas por su cuenta: si la persona tenía citas en ese período, se abre una tarea en la
 * bandeja de la administración para que alguien las reasigne o las reprograme con el tutor.
 */
final class FlagAppointmentsOfAbsentStaff
{
    public function __construct(private readonly Tasks $tasks, private readonly TenantContext $tenant, private readonly ClinicTime $clock) {}

    public function handle(StaffAbsenceRegistered $event): void
    {
        $this->tenant->runAs($event->organizationId, function () use ($event): void {
            $from = $this->clock->at($event->startsOn, $event->startsTime ?? '00:00')->utc();
            $to = ($event->endsTime !== null ? $this->clock->at($event->endsOn, $event->endsTime) : $this->clock->at($event->endsOn, '00:00')->addDay())->utc();

            $count = Appointment::query()->withoutGlobalScopes()->where('organization_id', $event->organizationId)->where('staff_id', $event->staffId)
                ->whereIn('status', AppointmentStatus::blocking())->where('starts_at', '<', $to)->where('ends_at', '>', $from)->count();
            if ($count === 0) {
                return;
            }

            $name = Staff::query()->whereKey($event->staffId)->value('full_name');
            $this->tasks->open(
                'scheduling.reassign',
                sprintf('Reasignar %d %s de %s', $count, $count === 1 ? 'cita' : 'citas', is_string($name) ? $name : 'una persona del personal'),
                Assignee::role('clinic_admin'),
                priority: TaskPriority::High,
                description: "Tiene una ausencia del {$event->startsOn} al {$event->endsOn}. Reasigna esas citas a otro profesional o reprográmalas con el tutor.",
                dedupeKey: "absence:{$event->absenceId}",
            );
        });
    }
}
