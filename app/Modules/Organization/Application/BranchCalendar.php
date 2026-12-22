<?php

namespace App\Modules\Organization\Application;

use App\Modules\Organization\Domain\PeruHolidays;
use App\Modules\Organization\Models\Holiday;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Cuándo atiende una sede: su horario semanal menos los feriados nacionales y los días no laborables de la clínica o
 * de la sede. Las horas son locales de la clínica. La agenda (H02) usa esto para no ofrecer turnos cerrados.
 */
final class BranchCalendar
{
    /**
     * @return array{date: string, open: bool, holiday: string|null, ranges: list<array{opens_at: string, closes_at: string}>}
     */
    public function day(string $branchId, CarbonImmutable $date): array
    {
        $holiday = $this->holidayName($branchId, $date);
        $ranges = $holiday !== null ? [] : $this->ranges($branchId, $date->isoWeekday());

        return ['date' => $date->toDateString(), 'open' => $ranges !== [], 'holiday' => $holiday, 'ranges' => $ranges];
    }

    /** ¿Está abierta en ese momento (hora local de la clínica)? */
    public function isOpenAt(string $branchId, CarbonImmutable $localMoment): bool
    {
        $time = $localMoment->format('H:i');
        foreach ($this->day($branchId, $localMoment->startOfDay())['ranges'] as $range) {
            if ($time >= $range['opens_at'] && $time < $range['closes_at']) {
                return true;
            }
        }

        return false;
    }

    public function holidayName(string $branchId, CarbonImmutable $date): ?string
    {
        $own = Holiday::query()
            ->whereDate('date', $date->toDateString())
            ->where(fn ($query) => $query->whereNull('branch_id')->orWhere('branch_id', $branchId))
            ->value('name');

        return is_string($own) ? $own : PeruHolidays::nameOf($date);
    }

    /**
     * @return list<array{opens_at: string, closes_at: string}>
     */
    private function ranges(string $branchId, int $weekday): array
    {
        return DB::table('branch_hours')->where('branch_id', $branchId)->where('weekday', $weekday)->orderBy('opens_at')
            ->get(['opens_at', 'closes_at'])
            ->map(fn (object $row): array => ['opens_at' => substr((string) $row->opens_at, 0, 5), 'closes_at' => substr((string) $row->closes_at, 0, 5)])
            ->all();
    }
}
