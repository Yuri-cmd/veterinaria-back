<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Los 25 departamentos del Perú (ubigeo INEI). Provincias y distritos se cargan desde el CSV oficial con
 * `php artisan vms:ubigeo:import`, para no transcribir a mano casi 1 900 distritos.
 */
return new class extends Migration
{
    public function up(): void
    {
        $rows = [];
        foreach ([
            '010000' => 'Amazonas',
            '020000' => 'Áncash',
            '030000' => 'Apurímac',
            '040000' => 'Arequipa',
            '050000' => 'Ayacucho',
            '060000' => 'Cajamarca',
            '070000' => 'Callao',
            '080000' => 'Cusco',
            '090000' => 'Huancavelica',
            '100000' => 'Huánuco',
            '110000' => 'Ica',
            '120000' => 'Junín',
            '130000' => 'La Libertad',
            '140000' => 'Lambayeque',
            '150000' => 'Lima',
            '160000' => 'Loreto',
            '170000' => 'Madre de Dios',
            '180000' => 'Moquegua',
            '190000' => 'Pasco',
            '200000' => 'Piura',
            '210000' => 'Puno',
            '220000' => 'San Martín',
            '230000' => 'Tacna',
            '240000' => 'Tumbes',
            '250000' => 'Ucayali',
        ] as $code => $name) {
            $rows[] = ['code' => $code, 'name' => $name, 'level' => 'department', 'parent_code' => null];
        }
        DB::table('ubigeos')->insertOrIgnore($rows);
    }

    public function down(): void
    {
        DB::table('ubigeos')->where('level', 'department')->delete();
    }
};
