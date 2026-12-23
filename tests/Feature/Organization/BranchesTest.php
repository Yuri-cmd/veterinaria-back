<?php

use App\Core\Features\ApplyPlan;
use App\Models\User;
use App\Modules\Organization\Application\Actions\OnboardOrganization;
use App\Modules\Organization\Models\Branch;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

function clinicaParaSedes(string $plan = 'complete', string $ruc = '20123456786', string $email = 'admin@sedes.test'): array
{
    $clinica = app(OnboardOrganization::class)->handle([
        'legal_name' => 'Clínica Sedes S.A.C.', 'ruc' => $ruc,
        'branch_name' => 'Sede principal', 'branch_code' => 'PRINCIPAL',
        'admin_name' => 'Administrador', 'admin_email' => $email, 'admin_password' => 'secreto-123',
        'plan' => $plan,
    ]);
    app(PermissionRegistrar::class)->setPermissionsTeamId($clinica['organization']->id);

    return $clinica;
}

it('administración crea una sede y queda en la bitácora', function (): void {
    $clinica = clinicaParaSedes();
    $this->actingAs($clinica['admin']);

    $sede = $this->postJson('/api/v1/branches', ['name' => 'Sede Norte', 'code' => 'NORTE', 'address' => 'Av. Principal 123'])
        ->assertCreated()->json('data');

    expect($sede['name'])->toBe('Sede Norte')->and($sede['status'])->toBe('active')->and($sede['lock_version'])->toBe(0);
    $this->getJson('/api/v1/branches')->assertOk()->assertJsonCount(2, 'data');
    expect(DB::table('audit_logs')->where('organization_id', $clinica['organization']->id)->where('auditable_type', Branch::class)->count())->toBeGreaterThan(0);
});

it('rechaza un código repetido y uno con formato inválido, bajo el campo', function (): void {
    $clinica = clinicaParaSedes();
    $this->actingAs($clinica['admin']);

    $this->postJson('/api/v1/branches', ['name' => 'Otra', 'code' => 'PRINCIPAL'])->assertUnprocessable()->assertJsonValidationErrors('code');
    $this->postJson('/api/v1/branches', ['name' => 'Otra', 'code' => 'sede norte'])->assertUnprocessable()->assertJsonValidationErrors('code');
    $this->postJson('/api/v1/branches', ['name' => 'X', 'code' => 'X1'])->assertUnprocessable()->assertJsonValidationErrors('name');
});

it('edita el nombre y la dirección con bloqueo de versión: otra persona lo cambió responde 409', function (): void {
    $clinica = clinicaParaSedes();
    $this->actingAs($clinica['admin']);
    $sede = $this->postJson('/api/v1/branches', ['name' => 'Sede Norte', 'code' => 'NORTE'])->json('data');

    $editada = $this->putJson("/api/v1/branches/{$sede['id']}", ['name' => 'Sede Norte Lima', 'address' => 'Jr. Nuevo 45', 'lock_version' => 0])
        ->assertOk()->json('data');
    expect($editada['name'])->toBe('Sede Norte Lima')->and($editada['lock_version'])->toBe(1);

    $this->putJson("/api/v1/branches/{$sede['id']}", ['name' => 'Tarde', 'lock_version' => 0])->assertConflict();
});

it('una sede inactiva deja de ofrecerse, pero la clínica no puede quedarse sin sedes activas', function (): void {
    $clinica = clinicaParaSedes();
    $this->actingAs($clinica['admin']);
    $sede = $this->postJson('/api/v1/branches', ['name' => 'Sede Norte', 'code' => 'NORTE'])->json('data');

    $this->putJson("/api/v1/branches/{$sede['id']}", ['status' => 'inactive', 'lock_version' => 0])->assertOk()->assertJsonPath('data.status', 'inactive');
    $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonCount(1, 'data.branches');
    $this->getJson('/api/v1/users/options')->assertOk()->assertJsonCount(1, 'data.branches');

    $principal = $clinica['branch']->id;
    $this->putJson("/api/v1/branches/{$principal}", ['status' => 'inactive', 'lock_version' => 0])
        ->assertUnprocessable()->assertJsonValidationErrors('status');
});

it('el plan limita las sedes activas; desactivar una libera su lugar', function (): void {
    $clinica = clinicaParaSedes('essential');
    $this->actingAs($clinica['admin']);

    $this->postJson('/api/v1/branches', ['name' => 'Sede Norte', 'code' => 'NORTE'])
        ->assertForbidden()->assertJsonPath('code', 'plan_limit_reached');

    app(ApplyPlan::class)->handle($clinica['organization']->id, 'professional');
    $sede = $this->postJson('/api/v1/branches', ['name' => 'Sede Norte', 'code' => 'NORTE'])->assertCreated()->json('data');
    $this->postJson('/api/v1/branches', ['name' => 'Sede Sur', 'code' => 'SUR'])->assertCreated();
    $this->postJson('/api/v1/branches', ['name' => 'Sede Este', 'code' => 'ESTE'])->assertForbidden();

    $this->putJson("/api/v1/branches/{$sede['id']}", ['status' => 'inactive', 'lock_version' => 0])->assertOk();
    $this->postJson('/api/v1/branches', ['name' => 'Sede Este', 'code' => 'ESTE'])->assertCreated();
});

it('el plan limita también los usuarios activos al invitar o reactivar', function (): void {
    $clinica = clinicaParaSedes('essential');
    $this->actingAs($clinica['admin']);
    $branch = $clinica['branch']->id;

    foreach (range(1, 4) as $n) {
        $this->postJson('/api/v1/users', ['name' => "Persona {$n}", 'email' => "p{$n}@sedes.test", 'roles' => ['receptionist'], 'branch_ids' => [$branch]])->assertCreated();
    }
    $this->postJson('/api/v1/users', ['name' => 'Persona 5', 'email' => 'p5@sedes.test', 'roles' => ['receptionist'], 'branch_ids' => [$branch]])
        ->assertForbidden()->assertJsonPath('code', 'plan_limit_reached');
});

it('quien no administra sedes no puede crearlas ni editarlas', function (): void {
    $clinica = clinicaParaSedes();
    $vet = User::query()->create(['name' => 'Vet', 'email' => 'vet@sedes.test', 'password' => 'secreto-123', 'status' => 'active', 'organization_id' => $clinica['organization']->id]);
    $vet->assignRole('veterinarian');
    $this->actingAs($vet);

    $this->postJson('/api/v1/branches', ['name' => 'Sede Norte', 'code' => 'NORTE'])->assertForbidden();
    $this->putJson("/api/v1/branches/{$clinica['branch']->id}", ['name' => 'Hackeada', 'lock_version' => 0])->assertForbidden();
});

it('una sede de otra clínica no se puede editar', function (): void {
    $alfa = clinicaParaSedes('complete', '20123456786', 'admin@alfa.test');
    $zeta = app(OnboardOrganization::class)->handle([
        'legal_name' => 'Clínica Zeta S.A.C.', 'ruc' => '20100070970',
        'branch_name' => 'Sede Zeta', 'branch_code' => 'ZETA',
        'admin_name' => 'Admin Zeta', 'admin_email' => 'admin@zeta.test', 'admin_password' => 'secreto-123',
    ]);
    app(PermissionRegistrar::class)->setPermissionsTeamId($alfa['organization']->id);

    $this->actingAs($alfa['admin']);
    $this->putJson("/api/v1/branches/{$zeta['branch']->id}", ['name' => 'Hackeada', 'lock_version' => 0])->assertNotFound();
});
