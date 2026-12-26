<?php

namespace App\Modules\Staff\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Core\Http\ApiProblem;
use App\Modules\Organization\Models\Branch;
use App\Modules\Staff\Application\Events\StaffAbsenceRegistered;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\StaffAbsence;
use App\Modules\Staff\Models\StaffOnCall;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Horario semanal, ausencias y guardias de una persona. Nada se borra: las ausencias y guardias se cancelan. */
final class ManageStaffSchedule
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Reemplaza el horario semanal de la persona en una sede. Sin tramos = vuelve a regir el horario de la sede.
     *
     * @param  list<array{weekday: int, opens_at: string, closes_at: string}>  $ranges
     */
    public function setWeekly(Staff $staff, Branch $branch, array $ranges): void
    {
        $this->assertActive($staff);
        $byDay = [];
        foreach ($ranges as $index => $range) {
            if ($range['opens_at'] >= $range['closes_at']) {
                throw ValidationException::withMessages(["ranges.{$index}.closes_at" => ['La hora de salida debe ser posterior a la de entrada.']]);
            }
            $byDay[$range['weekday']][] = [...$range, 'index' => $index];
        }
        foreach ($byDay as $dayRanges) {
            usort($dayRanges, fn (array $a, array $b): int => strcmp($a['opens_at'], $b['opens_at']));
            for ($i = 1; $i < count($dayRanges); $i++) {
                if ($dayRanges[$i]['opens_at'] < $dayRanges[$i - 1]['closes_at']) {
                    throw ValidationException::withMessages(["ranges.{$dayRanges[$i]['index']}.opens_at" => ['Este tramo se cruza con otro del mismo día.']]);
                }
            }
        }

        DB::transaction(function () use ($staff, $branch, $ranges): void {
            $before = DB::table('staff_schedule_blocks')->where('staff_id', $staff->id)->where('branch_id', $branch->id)->orderBy('weekday')->orderBy('starts_at')
                ->get(['weekday', 'starts_at', 'ends_at'])->map(fn (object $row): array => ['weekday' => $row->weekday, 'opens_at' => substr((string) $row->starts_at, 0, 5), 'closes_at' => substr((string) $row->ends_at, 0, 5)])->all();
            DB::table('staff_schedule_blocks')->where('staff_id', $staff->id)->where('branch_id', $branch->id)->delete();
            DB::table('staff_schedule_blocks')->insert(array_map(fn (array $range): array => [
                'id' => (string) Str::ulid(), 'organization_id' => $staff->organization_id, 'staff_id' => $staff->id, 'branch_id' => $branch->id,
                'weekday' => $range['weekday'], 'starts_at' => $range['opens_at'], 'ends_at' => $range['closes_at'],
            ], $ranges));
            $this->audit->record('staff.schedule.updated', Staff::class, $staff->id, ['branch' => $branch->id, 'ranges' => $before], ['branch' => $branch->id, 'ranges' => $ranges]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addAbsence(Staff $staff, array $data): StaffAbsence
    {
        $this->assertActive($staff);
        $absence = DB::transaction(function () use ($staff, $data): StaffAbsence {
            $absence = new StaffAbsence([
                'staff_id' => $staff->id, 'kind' => $data['kind'], 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'],
                'starts_time' => $data['starts_time'] ?? null, 'ends_time' => $data['ends_time'] ?? null,
                'note' => ($data['note'] ?? null) === null || trim((string) $data['note']) === '' ? null : trim((string) $data['note']),
                'status' => 'active', 'created_by' => Auth::id(),
            ]);
            $absence->save();

            return $absence->refresh();
        });
        event(new StaffAbsenceRegistered($staff->organization_id, $staff->id, $absence->id, $data['starts_on'], $data['ends_on'], $data['starts_time'] ?? null, $data['ends_time'] ?? null));

        return $absence;
    }

    public function cancelAbsence(StaffAbsence $absence, ?string $reason): StaffAbsence
    {
        if ($absence->status !== 'active') {
            throw new ApiProblem(409, 'Esta ausencia ya estaba cancelada.', 'already_cancelled');
        }
        $absence->status = 'cancelled';
        $absence->cancel_reason = $reason === null || trim($reason) === '' ? null : trim($reason);
        $absence->save();

        return $absence;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addOnCall(Staff $staff, Branch $branch, array $data): StaffOnCall
    {
        $this->assertActive($staff);
        $overlaps = StaffOnCall::query()->where('staff_id', $staff->id)->where('branch_id', $branch->id)->whereDate('on_date', $data['on_date'])->where('status', 'active')
            ->where('starts_time', '<', $data['ends_time'])->where('ends_time', '>', $data['starts_time'])->exists();
        if ($overlaps) {
            throw ValidationException::withMessages(['starts_time' => ['Ya tiene una guardia que se cruza con esas horas.']]);
        }
        $onCall = new StaffOnCall([
            'staff_id' => $staff->id, 'branch_id' => $branch->id, 'on_date' => $data['on_date'], 'starts_time' => $data['starts_time'], 'ends_time' => $data['ends_time'],
            'note' => ($data['note'] ?? null) === null || trim((string) $data['note']) === '' ? null : trim((string) $data['note']),
            'status' => 'active', 'created_by' => Auth::id(),
        ]);
        $onCall->save();

        return $onCall->refresh();
    }

    public function cancelOnCall(StaffOnCall $onCall): StaffOnCall
    {
        if ($onCall->status !== 'active') {
            throw new ApiProblem(409, 'Esta guardia ya estaba cancelada.', 'already_cancelled');
        }
        $onCall->status = 'cancelled';
        $onCall->save();

        return $onCall;
    }

    private function assertActive(Staff $staff): void
    {
        if (! $staff->isActive()) {
            throw new ApiProblem(409, 'Esta persona fue dada de baja: no se cambia su horario.', 'staff_offboarded');
        }
    }
}
