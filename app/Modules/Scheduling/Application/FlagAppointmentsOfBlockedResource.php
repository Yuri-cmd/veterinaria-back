<?php

namespace App\Modules\Scheduling\Application;

use App\Core\Tasks\Assignee;
use App\Core\Tasks\TaskPriority;
use App\Core\Tasks\Tasks;
use App\Core\Tenancy\TenantContext;
use App\Modules\Organization\Models\Resource;
use App\Modules\Scheduling\Application\Events\ResourceBlocked;
use App\Modules\Scheduling\Domain\AppointmentStatus;
use App\Modules\Scheduling\Models\Appointment;
use Carbon\CarbonImmutable;

/**
 * Bloquear un recurso no cancela citas por su cuenta: si ya había citas en ese tramo, se abre una tarea en la bandeja
 * de la administración para que alguien las reubique o las reprograme con el tutor.
 */
final class FlagAppointmentsOfBlockedResource
{
    public function __construct(private readonly Tasks $tasks, private readonly TenantContext $tenant) {}

    public function handle(ResourceBlocked $event): void
    {
        $this->tenant->runAs($event->organizationId, function () use ($event): void {
            $count = Appointment::query()->withoutGlobalScopes()->where('organization_id', $event->organizationId)->where('resource_id', $event->resourceId)
                ->whereIn('status', AppointmentStatus::blocking())
                ->where('starts_at', '<', CarbonImmutable::parse($event->endsAt))->where('blocks_until', '>', CarbonImmutable::parse($event->startsAt))->count();
            if ($count === 0) {
                return;
            }

            $name = Resource::query()->whereKey($event->resourceId)->value('name');
            $this->tasks->open(
                'scheduling.reassign',
                sprintf('Reubicar %d %s de %s', $count, $count === 1 ? 'cita' : 'citas', is_string($name) ? $name : 'un recurso bloqueado'),
                Assignee::role('clinic_admin'),
                priority: TaskPriority::High,
                description: "El recurso está bloqueado del {$event->startsOn} al {$event->endsOn}. Cambia esas citas a otro consultorio o reprográmalas con el tutor.",
                dedupeKey: "resource-block:{$event->blockId}",
            );
        });
    }
}
