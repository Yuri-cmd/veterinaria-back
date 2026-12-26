<?php

namespace App\Modules\Staff\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Organization\Models\Branch;
use App\Modules\Staff\Application\Actions\ManageStaffSchedule;
use App\Modules\Staff\Http\Requests\SetScheduleRequest;
use App\Modules\Staff\Http\Requests\StoreAbsenceRequest;
use App\Modules\Staff\Http\Requests\StoreOnCallRequest;
use App\Modules\Staff\Models\StaffAbsence;
use App\Modules\Staff\Models\StaffOnCall;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Horario semanal por sede, ausencias (vacaciones, licencias, permisos) y guardias de una persona del personal. */
class StaffScheduleController extends Controller
{
    public function show(string $staff): JsonResponse
    {
        $person = StaffController::find($staff);
        $weekly = DB::table('staff_schedule_blocks')->where('staff_id', $person->id)->orderBy('weekday')->orderBy('starts_at')->get(['branch_id', 'weekday', 'starts_at', 'ends_at']);
        $since = now()->subDays(30)->toDateString();

        return response()->json(['data' => [
            'branches' => $weekly->groupBy('branch_id')->map(fn ($rows, $branchId): array => [
                'branch_id' => $branchId,
                'ranges' => $rows->map(fn (object $row): array => ['weekday' => (int) $row->weekday, 'opens_at' => substr((string) $row->starts_at, 0, 5), 'closes_at' => substr((string) $row->ends_at, 0, 5)])->values()->all(),
            ])->values()->all(),
            'absences' => StaffAbsence::query()->where('staff_id', $person->id)->whereDate('ends_on', '>=', $since)->orderBy('starts_on')->get()->map(fn (StaffAbsence $a): array => self::absence($a))->all(),
            'on_call' => StaffOnCall::query()->where('staff_id', $person->id)->whereDate('on_date', '>=', $since)->orderBy('on_date')->orderBy('starts_time')->get()->map(fn (StaffOnCall $o): array => self::onCall($o))->all(),
        ]]);
    }

    public function setWeekly(SetScheduleRequest $request, string $staff, string $branch, ManageStaffSchedule $action): JsonResponse
    {
        /** @var list<array{weekday: int, opens_at: string, closes_at: string}> $ranges */
        $ranges = array_map(fn (array $range): array => ['weekday' => (int) $range['weekday'], 'opens_at' => (string) $range['opens_at'], 'closes_at' => (string) $range['closes_at']], $request->validated('ranges'));
        $action->setWeekly(StaffController::find($staff), Branch::query()->whereKey($branch)->firstOrFail(), $ranges);

        return $this->show($staff);
    }

    public function storeAbsence(StoreAbsenceRequest $request, string $staff, ManageStaffSchedule $action): JsonResponse
    {
        return response()->json(['data' => self::absence($action->addAbsence(StaffController::find($staff), $request->validated()))], 201);
    }

    public function cancelAbsence(Request $request, string $staff, string $absence, ManageStaffSchedule $action): JsonResponse
    {
        $model = StaffAbsence::query()->whereKey($absence)->where('staff_id', StaffController::find($staff)->id)->firstOrFail();

        return response()->json(['data' => self::absence($action->cancelAbsence($model, $request->validate(['reason' => ['nullable', 'string', 'max:200']])['reason'] ?? null))]);
    }

    public function storeOnCall(StoreOnCallRequest $request, string $staff, ManageStaffSchedule $action): JsonResponse
    {
        $branch = Branch::query()->whereKey((string) $request->validated('branch_id'))->firstOrFail();

        return response()->json(['data' => self::onCall($action->addOnCall(StaffController::find($staff), $branch, $request->validated()))], 201);
    }

    public function cancelOnCall(string $staff, string $onCall, ManageStaffSchedule $action): JsonResponse
    {
        $model = StaffOnCall::query()->whereKey($onCall)->where('staff_id', StaffController::find($staff)->id)->firstOrFail();

        return response()->json(['data' => self::onCall($action->cancelOnCall($model))]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function absence(StaffAbsence $absence): array
    {
        return [
            'id' => $absence->id, 'kind' => $absence->kind, 'kind_label' => StaffAbsence::KINDS[$absence->kind] ?? $absence->kind,
            'starts_on' => $absence->starts_on->toDateString(), 'ends_on' => $absence->ends_on->toDateString(),
            'starts_time' => $absence->starts_time === null ? null : substr($absence->starts_time, 0, 5),
            'ends_time' => $absence->ends_time === null ? null : substr($absence->ends_time, 0, 5),
            'note' => $absence->note, 'status' => $absence->status, 'cancel_reason' => $absence->cancel_reason,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function onCall(StaffOnCall $onCall): array
    {
        return [
            'id' => $onCall->id, 'branch_id' => $onCall->branch_id, 'on_date' => $onCall->on_date->toDateString(),
            'starts_time' => substr($onCall->starts_time, 0, 5), 'ends_time' => substr($onCall->ends_time, 0, 5), 'note' => $onCall->note, 'status' => $onCall->status,
        ];
    }
}
