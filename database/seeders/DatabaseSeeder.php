<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Auth\Application\Actions\SeedOrganizationRoles;
use App\Modules\Organization\Application\Actions\OnboardOrganization;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Siembra el catálogo de permisos siempre (es global y no tiene datos sensibles). La clínica de demostración y
     * su usuario de desarrollo solo se crean en el entorno local: nunca se siembran credenciales conocidas en
     * staging ni producción.
     */
    public function run(): void
    {
        app(SeedOrganizationRoles::class)->seedPermissions();

        if (! app()->environment('local')) {
            return;
        }

        if (User::query()->where('email', 'dev@vms.test')->exists()) {
            return;
        }

        app(OnboardOrganization::class)->handle([
            'legal_name' => 'Clínica Veterinaria Demo S.A.C.',
            'trade_name' => 'Veterinaria Demo',
            'ruc' => '20123456786',
            'branch_name' => 'Sede principal',
            'branch_code' => 'PRINCIPAL',
            'admin_name' => 'Usuario de desarrollo',
            'admin_email' => 'dev@vms.test',
            'admin_password' => 'secreto-123',
        ]);
    }
}
