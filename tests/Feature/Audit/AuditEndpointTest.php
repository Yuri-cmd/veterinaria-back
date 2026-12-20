<?php

use App\Models\User;
use App\Modules\Organization\Application\Actions\OnboardOrganization;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

function clinicaConAuditor(string $ruc, string $prefijo): array
{
    $clinica = app(OnboardOrganization::class)->handle([
        'legal_name' => "Clínica {$prefijo} S.A.C.", 'ruc' => $ruc,
        'branch_name' => 'Sede principal', 'branch_code' => 'PRINCIPAL',
        'admin_name' => 'Administrador', 'admin_email' => "admin@{$prefijo}.test", 'admin_password' => 'secreto-123',
    ]);

    $auditor = User::query()->create([
        'name' => 'Auditora', 'email' => "auditor@{$prefijo}.test", 'password' => 'secreto-123',
        'status' => User::STATUS_ACTIVE, 'organization_id' => $clinica['organization']->id,
    ]);
    app(PermissionRegistrar::class)->setPermissionsTeamId($clinica['organization']->id);
    $auditor->assignRole('auditor');

    return [...$clinica, 'auditor' => $auditor];
}

it('el auditor consulta la bitácora de su organización y nada de otra', function (): void {
    $a = clinicaConAuditor('20123456786', 'alfa');
    $b = clinicaConAuditor('20100070970', 'beta');

    $respuesta = $this->actingAs($a['auditor'])->getJson('/api/v1/audit/logs?per_page=100')->assertOk();

    $organizaciones = collect($respuesta->json('data'))->pluck('organization_id')->unique()->all();
    expect($organizaciones)->toBe([$a['organization']->id])
        ->and($respuesta->json('data'))->not->toBeEmpty();

    $eventos = $this->actingAs($a['auditor'])->getJson('/api/v1/audit/security-events?per_page=100')->assertOk();
    expect(collect($eventos->json('data'))->pluck('organization_id')->unique()->all())->toBe([$a['organization']->id])
        ->and(collect($eventos->json('data'))->pluck('organization_id'))->not->toContain($b['organization']->id);
});

it('exige el permiso audit.log.view', function (): void {
    $a = clinicaConAuditor('20123456786', 'alfa');
    $groomer = User::query()->create([
        'name' => 'Estética', 'email' => 'estetica@alfa.test', 'password' => 'secreto-123',
        'status' => User::STATUS_ACTIVE, 'organization_id' => $a['organization']->id,
    ]);
    app(PermissionRegistrar::class)->setPermissionsTeamId($a['organization']->id);
    $groomer->assignRole('groomer');

    // Antes de iniciar sesión como cualquiera (actingAs persiste en la prueba).
    $this->getJson('/api/v1/audit/logs')->assertUnauthorized();

    $this->actingAs($groomer)->getJson('/api/v1/audit/logs')->assertForbidden();
    $this->actingAs($groomer)->getJson('/api/v1/audit/security-events')->assertForbidden();
});

it('filtra por acción y tipo de evento y pagina con cursor', function (): void {
    $a = clinicaConAuditor('20123456786', 'alfa');

    $roles = $this->actingAs($a['auditor'])->getJson('/api/v1/audit/logs?action=role.attached')->assertOk();
    expect(collect($roles->json('data'))->pluck('action')->unique()->all())->toBe(['role.attached']);

    $cambios = $this->actingAs($a['auditor'])->getJson('/api/v1/audit/security-events?type=role_changed&severity=warning')->assertOk();
    expect(collect($cambios->json('data'))->pluck('type')->unique()->all())->toBe(['role_changed']);

    $pagina = $this->actingAs($a['auditor'])->getJson('/api/v1/audit/logs?per_page=2')->assertOk();
    expect($pagina->json('data'))->toHaveCount(2)
        ->and($pagina->json('meta.has_more'))->toBeTrue();

    $siguiente = $this->actingAs($a['auditor'])->getJson('/api/v1/audit/logs?per_page=2&cursor='.$pagina->json('meta.next_cursor'))->assertOk();
    expect($siguiente->json('data.0.seq'))->toBeLessThan($pagina->json('data.1.seq'));
});

it('valida los filtros', function (): void {
    $a = clinicaConAuditor('20123456786', 'alfa');

    $this->actingAs($a['auditor'])->getJson('/api/v1/audit/logs?per_page=1000')->assertStatus(422);
    $this->actingAs($a['auditor'])->getJson('/api/v1/audit/logs?from=2026-12-31&to=2026-01-01')->assertStatus(422);
    $this->actingAs($a['auditor'])->getJson('/api/v1/audit/security-events?severity=otra')->assertStatus(422);
});

it('consultar la bitácora no la modifica', function (): void {
    $a = clinicaConAuditor('20123456786', 'alfa');
    $antes = DB::table('audit_logs')->count();

    $this->actingAs($a['auditor'])->getJson('/api/v1/audit/logs')->assertOk();

    expect(DB::table('audit_logs')->count())->toBe($antes);
});

it('incluye el nombre del usuario que hizo el cambio, solo de su organización', function (): void {
    $a = clinicaConAuditor('20123456786', 'alfa');

    // Un cambio hecho con la sesión del auditor queda con su user_id.
    $this->actingAs($a['auditor']);
    $a['auditor']->forceFill(['name' => 'Auditora Renombrada'])->save();

    $respuesta = $this->actingAs($a['auditor'])->getJson('/api/v1/audit/logs?action=updated&per_page=100')->assertOk();
    $propios = collect($respuesta->json('data'))->where('user_id', $a['auditor']->id);

    expect($propios)->not->toBeEmpty()
        ->and($propios->pluck('user_name')->unique()->all())->toBe(['Auditora Renombrada']);
});

it('lista los usuarios de la organización para filtrar, sin datos sensibles ni de otras clínicas', function (): void {
    $a = clinicaConAuditor('20123456786', 'alfa');
    $b = clinicaConAuditor('20100070970', 'beta');

    $respuesta = $this->actingAs($a['auditor'])->getJson('/api/v1/audit/actors')->assertOk();
    $ids = collect($respuesta->json('data'))->pluck('id');

    expect($ids)->toContain($a['auditor']->id)
        ->and($ids)->not->toContain($b['auditor']->id)
        ->and(array_keys($respuesta->json('data.0')))->toBe(['id', 'name']);
});

it('el listado de usuarios para filtrar exige audit.log.view', function (): void {
    $a = clinicaConAuditor('20123456786', 'alfa');
    $groomer = User::query()->create([
        'name' => 'Estética', 'email' => 'estetica@alfa.test', 'password' => 'secreto-123',
        'status' => User::STATUS_ACTIVE, 'organization_id' => $a['organization']->id,
    ]);
    app(PermissionRegistrar::class)->setPermissionsTeamId($a['organization']->id);
    $groomer->assignRole('groomer');

    $this->actingAs($groomer)->getJson('/api/v1/audit/actors')->assertForbidden();
});
