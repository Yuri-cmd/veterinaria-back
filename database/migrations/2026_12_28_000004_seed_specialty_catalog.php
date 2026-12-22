<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Especialidades veterinarias base (catálogo `specialty`); cada clínica puede agregar las suyas. */
return new class extends Migration
{
    public function up(): void
    {
        $now = now()->utc()->format('Y-m-d H:i:s.u');
        $rows = [];
        $order = 0;
        foreach ([
            'medicina_interna' => 'Medicina interna',
            'cirugia_general' => 'Cirugía general',
            'traumatologia_y_ortopedia' => 'Traumatología y ortopedia',
            'anestesiologia' => 'Anestesiología',
            'dermatologia' => 'Dermatología',
            'cardiologia' => 'Cardiología',
            'oftalmologia' => 'Oftalmología',
            'odontologia' => 'Odontología',
            'neurologia' => 'Neurología',
            'oncologia' => 'Oncología',
            'diagnostico_por_imagenes' => 'Diagnóstico por imágenes',
            'patologia_clinica' => 'Patología clínica',
            'emergencias_y_cuidados_intensivos' => 'Emergencias y cuidados intensivos',
            'medicina_felina' => 'Medicina felina',
            'animales_exoticos' => 'Animales exóticos',
            'etologia' => 'Etología',
            'reproduccion' => 'Reproducción',
            'nutricion' => 'Nutrición',
        ] as $code => $name) {
            $rows[] = [
                'id' => (string) Str::ulid(), 'organization_id' => null, 'catalog' => 'specialty', 'code' => $code, 'name' => $name,
                'parent_code' => null, 'attributes_json' => null, 'is_active' => true, 'sort_order' => $order++, 'lock_version' => 0,
                'created_at' => $now, 'updated_at' => $now,
            ];
        }
        DB::table('catalog_items')->insertOrIgnore($rows);
    }

    public function down(): void
    {
        DB::table('catalog_items')->whereNull('organization_id')->where('catalog', 'specialty')->delete();
    }
};
