<?php

namespace App\Modules\Scheduling\Application;

use App\Core\States\StateMachine;
use App\Core\Tenancy\TenantContext;
use App\Modules\Patients\Application\Events\PatientDeceased;
use App\Modules\Scheduling\Domain\AppointmentStatus;
use App\Modules\Scheduling\Models\Appointment;
use Carbon\CarbonImmutable;

/**
 * C13: cuando un paciente fallece, sus citas futuras que aún no empezaron se cancelan con el motivo «Fallecimiento
 * del paciente». Las que ya están en atención no se tocan.
 */
final class CancelAppointmentsOfDeceasedPatient
{
    public function __construct(private readonly StateMachine $states, private readonly TenantContext $tenant) {}

    public function handle(PatientDeceased $event): void
    {
        $this->tenant->runAs($event->organizationId, function () use ($event): void {
            $pending = [AppointmentStatus::Requested, AppointmentStatus::Pending, AppointmentStatus::Confirmed, AppointmentStatus::Waiting];
            $appointments = Appointment::query()->withoutGlobalScopes()->where('organization_id', $event->organizationId)
                ->where('patient_id', $event->patientId)->whereIn('status', array_map(fn (AppointmentStatus $s): string => $s->value, $pending))
                ->where('starts_at', '>=', CarbonImmutable::now())->get();

            foreach ($appointments as $appointment) {
                $appointment->status_reason = 'Fallecimiento del paciente';
                $this->states->transition($appointment, 'status', AppointmentStatus::Cancelled, 'Fallecimiento del paciente');
            }
        });
    }
}
