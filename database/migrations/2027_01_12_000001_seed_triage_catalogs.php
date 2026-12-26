<?php

use App\Modules\Admission\Domain\TriageScales;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Las escalas del triaje pasan a ser catálogos del sistema para que cada clínica renombre o desactive opciones
 * (R15). Los códigos no cambian, así que lo ya registrado sigue siendo válido.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now()->utc()->format('Y-m-d H:i:s.u');
        $rows = [];
        $groups = ['triage_flag' => TriageScales::FLAGS];
        foreach (TriageScales::SCALES as $scale => $options) {
            $groups['triage_'.$scale] = $options;
        }
        foreach ($groups as $catalog => $options) {
            $order = 0;
            foreach ($options as $code => $name) {
                $rows[] = [
                    'id' => (string) Str::ulid(), 'organization_id' => null, 'catalog' => $catalog, 'code' => $code, 'name' => $name,
                    'parent_code' => null, 'attributes_json' => null, 'is_active' => true, 'sort_order' => $order++, 'lock_version' => 0,
                    'created_at' => $now, 'updated_at' => $now,
                ];
            }
        }
        DB::table('catalog_items')->insertOrIgnore($rows);
    }

    public function down(): void
    {
        DB::table('catalog_items')->where('catalog', 'like', 'triage\\_%')->delete();
    }
};
