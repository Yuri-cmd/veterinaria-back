<?php

namespace App\Modules\Organization\Application\Actions;

use App\Core\Features\ApplyPlan;
use App\Core\Features\FeatureCatalog;
use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Auth\Application\Actions\SeedOrganizationRoles;
use App\Modules\Clinical\Application\DefaultDiagnoses;
use App\Modules\Documents\Application\DefaultTemplates;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Organization;
use App\Modules\Pharmacy\Application\DefaultMedications;
use App\Modules\Scheduling\Application\DefaultServices;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * Alta de una clínica: organización + primera sede + administrador + roles base. Todo en una transacción.
 */
final class OnboardOrganization
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly SeedOrganizationRoles $seedRoles,
        private readonly PermissionRegistrar $registrar,
    ) {}

    /**
     * @param  array{legal_name: string, trade_name?: string|null, ruc: string, branch_name: string, branch_code: string, admin_name: string, admin_email: string, admin_password?: string|null, plan?: string}  $data
     * @return array{organization: Organization, branch: Branch, admin: User}
     */
    public function handle(array $data): array
    {
        return DB::transaction(function () use ($data): array {
            $organization = Organization::query()->create([
                'legal_name' => $data['legal_name'],
                'trade_name' => $data['trade_name'] ?? null,
                'ruc' => $data['ruc'],
            ]);

            $this->seedRoles->handle($organization->id);
            app(ApplyPlan::class)->handle($organization->id, $data['plan'] ?? FeatureCatalog::DEFAULT_PLAN);

            return $this->tenant->runAs($organization->id, function () use ($organization, $data): array {
                $branch = Branch::query()->create([
                    'name' => $data['branch_name'],
                    'code' => $data['branch_code'],
                ]);

                $admin = User::query()->create([
                    'name' => $data['admin_name'],
                    'email' => mb_strtolower(trim($data['admin_email'])),
                    // Sin contraseña (alta desde pantalla), la persona crea la suya con el enlace de invitación.
                    'password' => $data['admin_password'] ?? Str::random(48),
                    'status' => User::STATUS_ACTIVE,
                    'organization_id' => $organization->id,
                ]);

                $admin->branchScopes()->attach($branch->id, ['organization_id' => $organization->id]);
                app(DefaultServices::class)->seed();
                app(DefaultDiagnoses::class)->seed();
                app(DefaultMedications::class)->seed();
                app(DefaultTemplates::class)->seed();

                $this->registrar->setPermissionsTeamId($organization->id);
                $admin->assignRole('clinic_admin');

                return ['organization' => $organization, 'branch' => $branch, 'admin' => $admin];
            });
        });
    }
}
