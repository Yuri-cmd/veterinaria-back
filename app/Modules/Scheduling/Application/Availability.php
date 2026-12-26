<?php

namespace App\Modules\Scheduling\Application;

use App\Modules\Organization\Application\BranchCalendar;
use App\Modules\Scheduling\Domain\AppointmentStatus;
use App\Modules\Scheduling\Models\Appointment;
use App\Modules\Scheduling\Models\AppointmentService;
use Carbon\CarbonImmutable;

/**
 * Horas libres de un día: horario de la sede (sin feriados) − citas que ocupan al profesional o al recurso elegidos.
 * Las horas de trabajo de cada profesional se cruzan aquí cuando existan (H02, horarios del personal).
 */
final class Availability
{
    public const STEP_MINUTES = 15;

    public function __construct(private readonly BranchCalendar $calendar, private readonly ClinicTime $clock) {}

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
                if ($cursor > $now && ! $this->overlaps($busy, $cursor, $until)) {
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

        return Appointment::query()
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
}
