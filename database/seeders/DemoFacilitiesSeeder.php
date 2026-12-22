<?php

namespace Database\Seeders;

use App\Core\Tenancy\TenantContext;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Models\Resource;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Áreas, recursos y horario de ejemplo de la clínica demo, para probar la agenda en desarrollo. Solo en local y sin
 * duplicar: busca por código antes de crear.
 */
class DemoFacilitiesSeeder extends Seeder
{
    /** @var list<array{area: array{0: string, 1: string, 2: string}, resources: list<array{0: string, 1: string, 2: string}>}> */
    private const LAYOUT = [
        ['area' => ['CON', 'Consulta', 'consultation'], 'resources' => [['C-1', 'Consultorio 1', 'consulting_room'], ['C-2', 'Consultorio 2', 'consulting_room']]],
        ['area' => ['CIR', 'Cirugía', 'surgery'], 'resources' => [['QX-1', 'Quirófano 1', 'operating_room']]],
        ['area' => ['HOS', 'Hospitalización', 'hospitalization'], 'resources' => [['UCI-01', 'UCI 01', 'kennel'], ['BOX-02', 'Box 02', 'kennel'], ['BOX-04', 'Box 04', 'cage']]],
        ['area' => ['LAB', 'Laboratorio', 'laboratory'], 'resources' => [['EQ-HEM', 'Analizador hematológico', 'equipment']]],
    ];

    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $organization = Organization::query()->where('ruc', '20123456786')->first();
        if ($organization === null) {
            return;
        }

        app(TenantContext::class)->runAs($organization->id, function (): void {
            foreach (Branch::query()->get() as $branch) {
                foreach (self::LAYOUT as $block) {
                    [$code, $name, $kind] = $block['area'];
                    $area = Area::query()->firstOrCreate(['branch_id' => $branch->id, 'code' => $code], ['name' => $name, 'kind' => $kind]);
                    foreach ($block['resources'] as [$resourceCode, $resourceName, $type]) {
                        Resource::query()->firstOrCreate(
                            ['branch_id' => $branch->id, 'code' => $resourceCode],
                            ['name' => $resourceName, 'type' => $type, 'area_id' => $area->id],
                        );
                    }
                }

                if (! DB::table('branch_hours')->where('branch_id', $branch->id)->exists()) {
                    $rows = [];
                    foreach (range(1, 6) as $weekday) {
                        $rows[] = ['weekday' => $weekday, 'opens_at' => '09:00', 'closes_at' => $weekday === 6 ? '14:00' : '20:00'];
                    }
                    DB::table('branch_hours')->insert(array_map(fn (array $row): array => [
                        ...$row, 'id' => (string) Str::ulid(), 'organization_id' => $branch->organization_id, 'branch_id' => $branch->id,
                    ], $rows));
                }
            }
        });
    }
}
