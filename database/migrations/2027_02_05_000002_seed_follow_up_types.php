<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Tipos base de seguimiento (catálogo `follow_up_type`); cada clínica puede agregar los suyos. */
return new class extends Migration
{
    public function up(): void
    {
        $now = now()->utc()->format('Y-m-d H:i:s.u');
        $rows = [];
        $order = 0;
        foreach ([
            'control_presencial' => 'Control presencial',
            'llamada' => 'Llamada',
            'mensaje' => 'Mensaje',
            'revision_resultados' => 'Revisión de resultados',
            'postoperatorio' => 'Seguimiento postoperatorio',
            'post_alta' => 'Seguimiento después del alta',
        ] as $code => $name) {
            $rows[] = [
                'id' => (string) Str::ulid(), 'organization_id' => null, 'catalog' => 'follow_up_type', 'code' => $code, 'name' => $name,
                'parent_code' => null, 'attributes_json' => null, 'is_active' => true, 'sort_order' => $order++, 'lock_version' => 0,
                'created_at' => $now, 'updated_at' => $now,
            ];
        }
        DB::table('catalog_items')->insertOrIgnore($rows);
    }

    public function down(): void
    {
        DB::table('catalog_items')->whereNull('organization_id')->where('catalog', 'follow_up_type')->delete();
    }
};
