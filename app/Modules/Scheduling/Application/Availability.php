<?php

namespace App\Modules\Scheduling\Application;

use App\Modules\Organization\Application\BranchCalendar;
use App\Modules\Scheduling\Domain\AppointmentStatus;
use App\Modules\Scheduling\Models\Appointment;
use App\Modules\Scheduling\Models\AppointmentService;
use App\Modules\Scheduling\Models\ResourceBlock;
use App\Modules\Staff\Application\StaffAvailability;
use Carbon\CarbonImmutable;

/**
 * Horas libres de un día: horario de la sede (sin feriados) − citas que ocupan al profesional o al recurso elegidos − bloqueos del recurso.
 * Si se elige profesional, también se cruza con su horario semanal, sus guardias y sus ausencias.
 */
final class Availability
{
    public const STEP_MINUTES = 15;

    public function __construct(private readonly BranchCalendar $calendar, private readonly ClinicTime $clock, private readonly StaffAvailability $staff) {}

    /**
     * @return array{date: string, open: bool, holiday: string|null, slots: list<array{start: string, end: string}>}
     */
    public function day(string $branchId, string $date, AppointmentService $service, ?string $staffId, ?string $resourceId): array
    {
        $day = $this->calendar->day($branchId, CarbonImmutable::parse($date));
        $busy = $this->busy($date, $staffId, $resourceId);
        $now = CarbonImmutable::now();
        $slots = [];

        foreach ($day['ranges'] as $range) {
            $cursor = $this->clock->at($date, $range['opens_at']);
            $closes = $this->clock->at($date, $range['closes_at']);
            while ($cursor->addMinutes($service->duration_minutes) <= $closes) {
                $end = $cursor->addMinutes($service->duration_minutes);
                $until = $end->addMinutes($service->buffer_minutes);
                if ($cursor > $now && ! $this->overlaps($busy, $cursor, $until) && $this->staffCanAttend($staffId, $branchId, $date, $cursor, $end)) {
                    $slots[] = ['start' => $this->clock->local($cursor)->format('H:i'), 'end' => $this->clock->local($end)->format('H:i')];
                }
                $cursor = $cursor->addMinutes(self::STEP_MINUTES);
            }
        }

        return ['date' => $date, 'open' => $day['open'], 'holiday' => $day['holiday'], 'slots' => $slots];
    }

    /**
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private function busy(string $date, ?string $staffId, ?string $resourceId): array
    {
        if ($staffId === null && $resourceId === null) {
            return [];
        }
        $from = $this->clock->at($date, '00:00');

        $blocks = $resourceId === null ? [] : ResourceBlock::query()
            ->where('resource_id', $resourceId)->where('status', ResourceBlock::ACTIVE)
            ->where('starts_at', '<', $from->addDay())->where('ends_at', '>', $from)
            ->get(['starts_at', 'ends_at'])
            ->map(fn (ResourceBlock $block): array => [$block->starts_at, $block->ends_at])
            ->all();

        $appointments = Appointment::query()
            ->whereIn('status', AppointmentStatus::blocking())
            ->where('starts_at', '<', $from->addDay())->where('blocks_until', '>', $from)
            ->where(function ($query) use ($staffId, $resourceId): void {
                if ($staffId !== null) {
                    $query->orWhere('staff_id', $staffId);
                }
                if ($resourceId !== null) {
                    $query->orWhere('resource_id', $resourceId);
                }
            })
            ->get(['starts_at', 'blocks_until'])
            ->map(fn (Appointment $appointment): array => [$appointment->starts_at, $appointment->blocks_until])
            ->all();

        return [...$appointments, ...$blocks];
    }

    /**
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $busy
     */
    private function overlaps(array $busy, CarbonImmutable $start, CarbonImmutable $until): bool
    {
        foreach ($busy as [$from, $to]) {
            if ($from < $until && $to > $start) {
                return true;
            }
        }

        return false;
    }

    private function staffCanAttend(?string $staffId, string $branchId, string $date, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        return $staffId === null
            || $this->staff->reasonUnavailable($staffId, $branchId, $date, $this->clock->local($start)->format('H:i'), $this->clock->local($end)->format('H:i')) === null;
    }
}
