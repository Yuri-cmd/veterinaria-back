<?php

namespace Database\Seeders;

use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Auth\Application\Actions\SeedOrganizationRoles;
use App\Modules\Organization\Application\Actions\OnboardOrganization;
use App\Modules\Organization\Models\Branch;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class DatabaseSeeder extends Seeder
{
    private const DEV_PASSWORD = 'secreto-123';

    /**
     * Siembra el catálogo de permisos siempre (es global y no tiene datos sensibles). La clínica de demostración y
     * sus usuarios de desarrollo solo se crean en el entorno local: nunca se siembran credenciales conocidas en
     * staging ni producción.
     */
    public function run(): void
    {
        app(SeedOrganizationRoles::class)->seedPermissions();

        if (! app()->environment('local')) {
            return;
        }

        if (User::query()->where('email', 'dev@vms.test')->exists()) {
            $this->devPlatformUser();
            $this->devMedicalDirector();
            $this->call([DemoInboxSeeder::class, DemoFacilitiesSeeder::class, DemoPatientsSeeder::class]);

            return;
        }

        $demo = app(OnboardOrganization::class)->handle([
            'legal_name' => 'Clínica Veterinaria Demo S.A.C.',
            'trade_name' => 'Veterinaria Demo',
            'ruc' => '20123456786',
            'branch_name' => 'Sede Central',
            'branch_code' => 'CENTRAL',
            'admin_name' => 'Usuario de desarrollo',
            'admin_email' => 'dev@vms.test',
            'admin_password' => self::DEV_PASSWORD,
        ]);

        $organizationId = $demo['organization']->id;

        app(TenantContext::class)->runAs($organizationId, function () use ($demo, $organizationId): void {
            $norte = Branch::query()->create(['name' => 'Sede Norte', 'code' => 'NORTE']);

            // Un usuario por rol para probar menús y permisos. Los de una sola sede no ven el selector.
            $this->devUser($organizationId, 'Dra. Sofía Martínez', 'vet@vms.test', 'veterinarian', [$demo['branch'], $norte]);
            $this->devUser($organizationId, 'Rosa Quispe', 'recepcion@vms.test', 'receptionist', [$demo['branch']]);
            $this->devUser($organizationId, 'Marco Vargas', 'laboratorio@vms.test', 'lab_technician', [$demo['branch']]);
            $this->devUser($organizationId, 'Elena Ríos', 'auditor@vms.test', 'auditor', []);
        });

        $this->devPlatformUser();
        $this->devMedicalDirector();
        $this->call([DemoInboxSeeder::class, DemoFacilitiesSeeder::class]);
    }

    /** Dirección médica: confirma diagnósticos y administra el catálogo de medicamentos. Solo en local. */
    private function devMedicalDirector(): void
    {
        if (User::query()->where('email', 'director@vms.test')->exists()) {
            return;
        }

        $organizationId = (string) User::query()->where('email', 'dev@vms.test')->value('organization_id');
        app(TenantContext::class)->runAs($organizationId, function () use ($organizationId): void {
            $this->devUser($organizationId, 'Luis Paredes', 'director@vms.test', 'medical_director', [Branch::query()->where('code', 'CENTRAL')->firstOrFail()]);
        });
    }

    /** Personal de la plataforma (soporte): sin clínica propia, administra planes y accesos de emergencia. Solo en local. */
    private function devPlatformUser(): void
    {
        if (User::query()->where('email', 'plataforma@vms.test')->exists()) {
            return;
        }

        $user = User::query()->create([
            'name' => 'Soporte de la plataforma',
            'email' => 'plataforma@vms.test',
            'password' => self::DEV_PASSWORD,
            'status' => User::STATUS_ACTIVE,
            'organization_id' => null,
        ]);
        $user->forceFill(['is_platform_admin' => true])->save();
    }

    /**
     * @param  list<Branch>  $branches
     */
    private function devUser(string $organizationId, string $name, string $email, string $role, array $branches): void
    {
        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => self::DEV_PASSWORD,
            'status' => User::STATUS_ACTIVE,
            'organization_id' => $organizationId,
        ]);

        foreach ($branches as $branch) {
            $user->branchScopes()->attach($branch->id, ['organization_id' => $organizationId]);
        }

        app(PermissionRegistrar::class)->setPermissionsTeamId($organizationId);
        $user->assignRole($role);
    }
}
