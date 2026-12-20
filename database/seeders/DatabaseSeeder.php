<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Solo crea el usuario de desarrollo en el entorno local: nunca siembra credenciales conocidas
     * en staging ni producción.
     */
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        User::query()->updateOrCreate(
            ['email' => 'dev@vms.test'],
            ['name' => 'Usuario de desarrollo', 'password' => 'secreto-123', 'status' => User::STATUS_ACTIVE],
        );
    }
}
