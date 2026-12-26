<?php

namespace App\Modules\Staff\Application;

use App\Modules\Staff\Models\StaffAbsence;
use App\Modules\Staff\Models\StaffOnCall;
use Illuminate\Support\Facades\DB;

/**
 * Cuándo puede atender una persona: su horario semanal en esa sede, más sus guardias, menos sus ausencias. Todo en
 * hora local de la clínica. Una persona sin horario propio en la sede no tiene restricción: rige el de la sede.
 */
final class StaffAvailability
{
    /**
     * Tramos en que trabaja ese día en esa sede, o null si no tiene horario propio (sin restricción).
     *
     * @return list<array{from: string, to: string}>|null
     */
    public function windows(string $staffId, string $branchId, string $date): ?array
    {
        $weekly = DB::table('staff_schedule_blocks')->where('staff_id', $staffId)->where('branch_id', $branchId);
        if (! (clone $weekly)->exists()) {
            return null;
        }
        $weekday = (int) date('N', (int) strtotime($date));
        $windows = (clone $weekly)->where('weekday', $weekday)->get(['starts_at', 'ends_at'])
            ->map(fn (object $row): array => ['from' => substr((string) $row->starts_at, 0, 5), 'to' => substr((string) $row->ends_at, 0, 5)])->all();

        $guardias = StaffOnCall::query()->where('staff_id', $staffId)->where('branch_id', $branchId)->whereDate('on_date', $date)->where('status', 'active')->get(['starts_time', 'ends_time'])
            ->map(fn (StaffOnCall $row): array => ['from' => substr($row->starts_time, 0, 5), 'to' => substr($row->ends_time, 0, 5)])->all();

        $all = [...$windows, ...$guardias];
        usort($all, fn (array $a, array $b): int => strcmp($a['from'], $b['from']));

        return $all;
    }

    /**
     * Ausencias activas que tocan ese día. Un día completo se expresa 00:00–24:00.
     *
     * @return list<array{from: string, to: string, kind: string}>
     */
    public function absences(string $staffId, string $date): array
    {
        return StaffAbsence::query()->where('staff_id', $staffId)->where('status', 'active')
            ->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)->get()
            ->map(fn (StaffAbsence $absence): array => [
                'from' => $absence->starts_time === null ? '00:00' : substr($absence->starts_time, 0, 5),
                'to' => $absence->ends_time === null ? '24:00' : substr($absence->ends_time, 0, 5),
                'kind' => $absence->kind,
            ])->all();
    }

    /** Motivo por el que no puede atender de `from` a `to` ese día, o null si puede. */
    public function reasonUnavailable(string $staffId, string $branchId, string $date, string $from, string $to): ?string
    {
        foreach ($this->absences($staffId, $date) as $absence) {
            if ($absence['from'] < $to && $absence['to'] > $from) {
                return 'El profesional está ausente ('.mb_strtolower(StaffAbsence::KINDS[$absence['kind']] ?? 'ausencia').').';
            }
        }
        $windows = $this->windows($staffId, $branchId, $date);
        if ($windows === null) {
            return null;
        }
        foreach ($windows as $window) {
            if ($from >= $window['from'] && $to <= $window['to']) {
                return null;
            }
        }

        return 'El profesional no trabaja en ese horario.';
    }
}
