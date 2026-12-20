<?php

use App\Core\Tenancy\Exceptions\TenantViolation;
use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Organization\Application\Actions\OnboardOrganization;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Organization;
use Illuminate\Database\QueryException;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

/**
 * @return array{organization: Organization, branch: Branch, admin: User}
 */
function crearClinica(string $ruc, string $correo): array
{
    return app(OnboardOrganization::class)->handle([
        'legal_name' => "Clínica {$ruc} S.A.C.",
        'ruc' => $ruc,
        'branch_name' => 'Sede principal',
        'branch_code' => 'PRINCIPAL',
        'admin_name' => 'Administrador',
        'admin_email' => $correo,
        'admin_password' => 'secreto-123',
    ]);
}

function conRol(array $clinica, string $rol, string $correo, array $sedes): User
{
    $usuario = User::query()->create([
        'name' => $rol,
        'email' => $correo,
        'password' => 'secreto-123',
        'status' => User::STATUS_ACTIVE,
        'organization_id' => $clinica['organization']->id,
    ]);

    foreach ($sedes as $sede) {
        $usuario->branchScopes()->attach($sede->id, ['organization_id' => $clinica['organization']->id]);
    }

    app(PermissionRegistrar::class)->setPermissionsTeamId($clinica['organization']->id);
    $usuario->assignRole($rol);

    return $usuario;
}

it('un usuario solo ve las sedes de su organización (C01)', function (): void {
    $a = crearClinica('20123456786', 'admin-a@clinica.test');
    $b = crearClinica('20100070970', 'admin-b@clinica.test');

    $respuesta = $this->actingAs($a['admin'])->getJson('/api/v1/branches')->assertOk();

    expect(collect($respuesta->json('data'))->pluck('id')->all())
        ->toBe([$a['branch']->id])
        ->not->toContain($b['branch']->id);
});

it('rechaza una sede activa de otra organización con el mismo mensaje que una inexistente', function (): void {
    $a = crearClinica('20123456786', 'admin-a@clinica.test');
    $b = crearClinica('20100070970', 'admin-b@clinica.test');

    $ajena = $this->actingAs($a['admin'])->withHeader('X-Branch-Id', $b['branch']->id)->getJson('/api/v1/branches');
    $inexistente = $this->actingAs($a['admin'])->withHeader('X-Branch-Id', '01JZZZZZZZZZZZZZZZZZZZZZZZ')->getJson('/api/v1/branches');

    $ajena->assertForbidden();
    $inexistente->assertForbidden();
    expect($ajena->json('detail'))->toBe($inexistente->json('detail'));
});

it('un usuario con alcance en la sede A no puede activar la sede B de su misma organización', function (): void {
    $clinica = crearClinica('20123456786', 'admin-a@clinica.test');
    $sedeB = app(TenantContext::class)->runAs(
        $clinica['organization']->id,
        fn () => Branch::query()->create(['name' => 'Sede B', 'code' => 'B']),
    );
    $recepcion = conRol($clinica, 'receptionist', 'recepcion@clinica.test', [$clinica['branch']]);

    $this->actingAs($recepcion)->withHeader('X-Branch-Id', $sedeB->id)->getJson('/api/v1/auth/me')->assertForbidden();
    $this->actingAs($recepcion)->withHeader('X-Branch-Id', $clinica['branch']->id)->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.active_branch_id', $clinica['branch']->id);
});

it('con una sola sede asignada la usa como sede activa por defecto', function (): void {
    $clinica = crearClinica('20123456786', 'admin-a@clinica.test');

    $this->actingAs($clinica['admin'])->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.active_branch_id', $clinica['branch']->id);
});

it('sin organización activa los modelos de negocio no devuelven datos (falla cerrado)', function (): void {
    crearClinica('20123456786', 'admin-a@clinica.test');

    expect(app(TenantContext::class)->hasOrganization())->toBeFalse()
        ->and(Branch::query()->count())->toBe(0);
});

it('no permite crear datos sin organización activa ni en otra organización', function (): void {
    $a = crearClinica('20123456786', 'admin-a@clinica.test');
    $b = crearClinica('20100070970', 'admin-b@clinica.test');

    expect(fn () => Branch::query()->create(['name' => 'Huérfana', 'code' => 'X']))
        ->toThrow(TenantViolation::class);

    expect(fn () => app(TenantContext::class)->runAs(
        $a['organization']->id,
        fn () => Branch::query()->create(['name' => 'Intrusa', 'code' => 'Y', 'organization_id' => $b['organization']->id]),
    ))->toThrow(TenantViolation::class);
});

it('la base de datos impide un alcance de sede que apunta a otra organización', function (): void {
    $a = crearClinica('20123456786', 'admin-a@clinica.test');
    $b = crearClinica('20100070970', 'admin-b@clinica.test');

    expect(fn () => $a['admin']->branchScopes()->attach($b['branch']->id, ['organization_id' => $a['organization']->id]))
        ->toThrow(QueryException::class);
});

it('el contexto de una petición no se filtra a la siguiente', function (): void {
    $a = crearClinica('20123456786', 'admin-a@clinica.test');

    $this->actingAs($a['admin'])->getJson('/api/v1/branches')->assertOk();
    app()->forgetScopedInstances();

    expect(app(TenantContext::class)->organizationId())->toBeNull();
});

it('exige sesión para consultar sedes', function (): void {
    $this->getJson('/api/v1/branches')->assertUnauthorized();
});
