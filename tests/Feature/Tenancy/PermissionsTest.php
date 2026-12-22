<?php

use App\Core\Features\FeatureCatalog;
use App\Models\User;
use App\Modules\Auth\Domain\PermissionCatalog;
use App\Modules\Organization\Application\Actions\OnboardOrganization;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');

    $this->clinica = app(OnboardOrganization::class)->handle([
        'legal_name' => 'Clínica Demo S.A.C.',
        'ruc' => '20123456786',
        'branch_name' => 'Sede principal',
        'branch_code' => 'PRINCIPAL',
        'admin_name' => 'Administrador',
        'admin_email' => 'admin@clinica.test',
        'admin_password' => 'secreto-123',
    ]);
});

function usuarioConRol(array $clinica, string $rol, string $correo): User
{
    $usuario = User::query()->create([
        'name' => $rol, 'email' => $correo, 'password' => 'secreto-123',
        'status' => User::STATUS_ACTIVE, 'organization_id' => $clinica['organization']->id,
    ]);
    $usuario->branchScopes()->attach($clinica['branch']->id, ['organization_id' => $clinica['organization']->id]);
    app(PermissionRegistrar::class)->setPermissionsTeamId($clinica['organization']->id);
    $usuario->assignRole($rol);

    return $usuario;
}

it('el onboarding crea los roles base de la organización con sus permisos', function (): void {
    app(PermissionRegistrar::class)->setPermissionsTeamId($this->clinica['organization']->id);

    $roles = Role::query()->pluck('name')->all();

    expect($roles)->toEqualCanonicalizing(PermissionCatalog::roleNames())
        ->and($this->clinica['admin']->fresh()->hasRole('clinic_admin'))->toBeTrue();
});

it('el administrador puede ver sedes y el personal sin permiso de sedes no', function (): void {
    $this->actingAs($this->clinica['admin'])->getJson('/api/v1/branches')->assertOk();

    $groomer = usuarioConRol($this->clinica, 'groomer', 'estetica@clinica.test');
    $this->actingAs($groomer)->getJson('/api/v1/branches')->assertForbidden();
});

it('un rol operativo no recibe atribuciones profesionales ni administrativas (§27)', function (): void {
    foreach (['receptionist', 'groomer', 'boarding_keeper', 'customer_service', 'imaging_technician', 'lab_technician'] as $rol) {
        $permisos = PermissionCatalog::permissionsFor($rol);

        expect($permisos)->not->toContain('pharmacy.prescription.issue')
            ->not->toContain('clinical.diagnosis.validate')
            ->not->toContain('clinical.encounter.close')
            ->not->toContain('admin.users.manage');
    }

    expect(PermissionCatalog::permissionsFor('nurse_assistant'))->not->toContain('pharmacy.prescription.issue')
        ->not->toContain('clinical.diagnosis.validate');
});

it('el auditor es de solo lectura', function (): void {
    $acciones = collect(PermissionCatalog::permissionsFor('auditor'))
        ->reject(fn (string $p) => preg_match('/\.(view|export|download|all_access)$/', $p) === 1);

    expect($acciones->all())->toBe([]);
});

it('un cambio de permisos surte efecto en la siguiente petición sin reiniciar la sesión', function (): void {
    $recepcion = usuarioConRol($this->clinica, 'receptionist', 'recepcion@clinica.test');
    $this->actingAs($recepcion)->getJson('/api/v1/branches')->assertForbidden();

    app(PermissionRegistrar::class)->setPermissionsTeamId($this->clinica['organization']->id);
    Role::findByName('receptionist', 'web')->givePermissionTo('admin.branches.view');

    $this->actingAs($recepcion->fresh())->getJson('/api/v1/branches')->assertOk();
});

it('los roles de una organización no se aplican a otra', function (): void {
    $otra = app(OnboardOrganization::class)->handle([
        'legal_name' => 'Otra Clínica S.A.C.', 'ruc' => '20100070970',
        'branch_name' => 'Central', 'branch_code' => 'C',
        'admin_name' => 'Otro Admin', 'admin_email' => 'otro@clinica.test', 'admin_password' => 'secreto-123',
    ]);

    app(PermissionRegistrar::class)->setPermissionsTeamId($this->clinica['organization']->id);
    Role::findByName('receptionist', 'web')->givePermissionTo('admin.branches.view');

    $ajeno = usuarioConRol($otra, 'receptionist', 'recepcion@otra.test');

    $this->actingAs($ajeno)->getJson('/api/v1/branches')->assertForbidden();
});

it('el personal de la plataforma no tiene acceso clínico ni de organización', function (): void {
    $super = User::query()->create([
        'name' => 'Soporte', 'email' => 'soporte@vms.test', 'password' => 'secreto-123',
        'status' => User::STATUS_ACTIVE,
    ]);
    $super->forceFill(['is_platform_admin' => true])->save();

    expect($super->can('platform.organizations.manage'))->toBeTrue()
        ->and($super->can('clinical.encounter.view'))->toBeFalse();

    $this->actingAs($super)->getJson('/api/v1/branches')->assertForbidden();
    $this->actingAs($super)->withHeader('X-Branch-Id', $this->clinica['branch']->id)->getJson('/api/v1/auth/me')->assertForbidden();
});

it('/me entrega organización, sedes, roles y permisos del usuario', function (): void {
    $this->actingAs($this->clinica['admin'])->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.organization.ruc', '20123456786')
        ->assertJsonPath('data.branches.0.code', 'PRINCIPAL')
        ->assertJsonPath('data.roles', ['clinic_admin'])
        ->assertJsonPath('data.is_platform_admin', false)
        ->assertJsonFragment(['admin.branches.view'])
        ->assertJsonPath('data.features', collect(FeatureCatalog::PLANS['complete']['features'])->sort()->values()->all())
        ->assertJsonPath('data.features_read_only', []);
});

it('el catálogo de permisos usa el formato modulo.recurso.accion y está sembrado', function (): void {
    foreach (PermissionCatalog::permissions() as $permiso) {
        expect($permiso)->toMatch('/^[a-z_]+\.[a-z_]+\.[a-z_]+$/');
    }

    expect(Permission::query()->count())->toBe(count(PermissionCatalog::permissions()) + count(PermissionCatalog::PLATFORM));
});
