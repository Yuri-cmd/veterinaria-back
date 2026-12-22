<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Modules\Organization\Application\Actions\SetBranchHours;
use App\Modules\Organization\Application\BranchCalendar;
use App\Modules\Organization\Domain\PeruHolidays;
use App\Modules\Organization\Http\Controllers\Concerns\FindsBranch;
use App\Modules\Organization\Http\Requests\SetBranchHoursRequest;
use App\Modules\Organization\Http\Requests\StoreHolidayRequest;
use App\Modules\Organization\Models\Holiday;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** Horario de atención por sede y días no laborables. */
class CalendarController extends Controller
{
    use FindsBranch;

    public function hours(string $branch): JsonResponse
    {
        $branch = $this->branch($branch);
        $rows = DB::table('branch_hours')->where('branch_id', $branch->id)->orderBy('weekday')->orderBy('opens_at')->get(['weekday', 'opens_at', 'closes_at'])
            ->map(fn (object $row): array => ['weekday' => (int) $row->weekday, 'opens_at' => substr((string) $row->opens_at, 0, 5), 'closes_at' => substr((string) $row->closes_at, 0, 5)]);

        return response()->json(['data' => $rows]);
    }

    public function setHours(SetBranchHoursRequest $request, string $branch, SetBranchHours $action): JsonResponse
    {
        $branch = $this->branch($branch);
        /** @var list<array{weekday: int, opens_at: string, closes_at: string}> $ranges */
        $ranges = array_map(fn (array $range): array => [
            'weekday' => (int) $range['weekday'], 'opens_at' => (string) $range['opens_at'], 'closes_at' => (string) $range['closes_at'],
        ], $request->validated('ranges'));
        $action->handle($branch, $ranges);

        return $this->hours($branch->id);
    }

    /** Un día concreto: si abre, en qué tramos, y si es feriado. */
    public function day(Request $request, string $branch, BranchCalendar $calendar): JsonResponse
    {
        $branch = $this->branch($branch);
        $date = $request->query('date');
        $day = is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? CarbonImmutable::parse($date) : CarbonImmutable::now($this->timezone())->startOfDay();

        return response()->json(['data' => $calendar->day($branch->id, $day)]);
    }

    /** Feriados nacionales del año y días no laborables de la clínica y de sus sedes. */
    public function holidays(Request $request): JsonResponse
    {
        $year = $request->integer('year', (int) CarbonImmutable::now($this->timezone())->year);
        $year = max(2000, min(2100, $year));
        $national = [];
        foreach (PeruHolidays::forYear($year) as $date => $name) {
            $national[] = ['id' => null, 'date' => $date, 'name' => $name, 'branch_id' => null, 'national' => true];
        }
        $own = Holiday::query()->whereYear('date', $year)->orderBy('date')->get()
            ->map(fn (Holiday $holiday): array => ['id' => $holiday->id, 'date' => $holiday->date->toDateString(), 'name' => $holiday->name, 'branch_id' => $holiday->branch_id, 'national' => false]);

        return response()->json(['data' => collect([...$national, ...$own])->sortBy('date')->values()]);
    }

    public function storeHoliday(StoreHolidayRequest $request): JsonResponse
    {
        $branchId = $request->input('branch_id');
        if (is_string($branchId)) {
            $this->branch($branchId);
        }
        $holiday = Holiday::query()->create($request->validated());

        return response()->json(['data' => ['id' => $holiday->id, 'date' => $holiday->date->toDateString(), 'name' => $holiday->name, 'branch_id' => $holiday->branch_id, 'national' => false]], 201);
    }

    public function destroyHoliday(string $holiday): Response
    {
        Holiday::query()->whereKey($holiday)->firstOrFail()->delete();

        return response()->noContent();
    }

    private function timezone(): string
    {
        $organizationId = app(TenantContext::class)->organizationId();
        $timezone = DB::table('organizations')->where('id', $organizationId)->value('timezone');

        return is_string($timezone) ? $timezone : 'America/Lima';
    }
}
