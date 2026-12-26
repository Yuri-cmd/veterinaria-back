<?php

namespace App\Modules\Scheduling\Application;

use App\Core\Tenancy\TenantContext;
use App\Modules\Scheduling\Domain\AppointmentStatus;
use App\Modules\Scheduling\Models\Appointment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Qué citas chocan con un tramo. Choca el mismo profesional, el mismo recurso exclusivo o el mismo paciente cuando
 * los tramos ocupados (inicio → fin + preparación) se cruzan.
 */
final class Conflicts
{
    /**
     * @return Collection<int, array{kind: string, appointment: Appointment}>
     */
    public function find(CarbonImmutable $start, CarbonImmutable $blocksUntil, ?string $staffId, ?string $resourceId, string $patientId, ?string $exceptId = null): Collection
    {
        $found = Appointment::query()
            ->withoutGlobalScopes()->where('organization_id', $this->organizationId())
            ->whereIn('status', AppointmentStatus::blocking())
            ->where('starts_at', '<', $blocksUntil)->where('blocks_until', '>', $start)
            ->when($exceptId !== null, fn ($query) => $query->where('id', '!=', $exceptId))
            ->where(function ($query) use ($staffId, $resourceId, $patientId): void {
                $query->where('patient_id', $patientId);
                if ($staffId !== null) {
                    $query->orWhere('staff_id', $staffId);
                }
                if ($resourceId !== null) {
                    $query->orWhere('resource_id', $resourceId);
                }
            })
            ->orderBy('starts_at')->get();

        $conflicts = collect();
        foreach ($found as $appointment) {
            $kind = match (true) {
                $staffId !== null && $appointment->staff_id === $staffId => 'staff',
                $resourceId !== null && $appointment->resource_id === $resourceId => 'resource',
                default => 'patient',
            };
            $conflicts->push(['kind' => $kind, 'appointment' => $appointment]);
        }

        return $conflicts;
    }

    private function organizationId(): string
    {
        return (string) app(TenantContext::class)->organizationId();
    }
}
