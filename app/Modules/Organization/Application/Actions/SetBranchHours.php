<?php

namespace App\Modules\Organization\Application\Actions;

use App\Core\Audit\AuditLogger;
use App\Modules\Organization\Models\Branch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Reemplaza el horario semanal de una sede. Los tramos de un mismo día no pueden cruzarse. */
final class SetBranchHours
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  list<array{weekday: int, opens_at: string, closes_at: string}>  $ranges
     */
    public function handle(Branch $branch, array $ranges): void
    {
        $byDay = [];
        foreach ($ranges as $index => $range) {
            if ($range['opens_at'] >= $range['closes_at']) {
                throw ValidationException::withMessages(["ranges.{$index}.closes_at" => ['La hora de cierre debe ser posterior a la de apertura.']]);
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

        DB::transaction(function () use ($branch, $ranges): void {
            $before = DB::table('branch_hours')->where('branch_id', $branch->id)->orderBy('weekday')->orderBy('opens_at')
                ->get(['weekday', 'opens_at', 'closes_at'])->map(fn (object $row): array => (array) $row)->all();
            DB::table('branch_hours')->where('branch_id', $branch->id)->delete();
            DB::table('branch_hours')->insert(array_map(fn (array $range): array => [
                'id' => (string) Str::ulid(),
                'organization_id' => $branch->organization_id,
                'branch_id' => $branch->id,
                'weekday' => $range['weekday'],
                'opens_at' => $range['opens_at'],
                'closes_at' => $range['closes_at'],
            ], $ranges));

            $this->audit->record('branch.hours.updated', Branch::class, $branch->id, ['ranges' => $before], ['ranges' => $ranges]);
        });
    }
}
