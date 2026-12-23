<?php

use App\Core\Support\SupportAccess;
use App\Core\Support\SupportAccessGrant;
use App\Core\Tasks\Alert;
use App\Models\User;
use App\Modules\Organization\Application\Actions\OnboardOrganization;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * R6: el soporte de la plataforma no tiene acceso clínico salvo un acceso de emergencia con motivo, de corta duración,
 * en solo lectura, que la clínica ve y puede revocar.
 */
beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

function clinicaConSoporte(string $ruc = '20123456786', string $prefijo = 'alfa'): array
{
    $clinica = app(OnboardOrganization::class)->handle([
        'legal_name' => "Clínica {$prefijo} S.A.C.", 'ruc' => $ruc,
        'branch_name' => 'Sede principal', 'branch_code' => 'PRINCIPAL',
        'admin_name' => 'Administrador', 'admin_email' => "admin@{$prefijo}.test", 'admin_password' => 'secreto-123',
    ]);
    app(PermissionRegistrar::class)->setPermissionsTeamId($clinica['organization']->id);

    return $clinica;
}

function personalDeSoporte(): User
{
    $soporte = User::query()->create(['name' => 'Ana de Soporte', 'email' => 'soporte@vms.test', 'password' => 'secreto-123']);
    $soporte->forceFill(['is_platform_admin' => true])->save();

    return $soporte;
}

/** Abre el acceso por el servicio, para pruebas que luego actúan como otro usuario. */
function abrirAcceso(User $soporte, string $organizationId, int $minutos = 60): SupportAccessGrant
{
    return app(SupportAccess::class)->grant($soporte, $organizationId, MOTIVO, $minutos);
}

const MOTIVO = 'Ticket 4821: la clínica no puede cerrar la caja del día.';

it('sin un acceso de emergencia el soporte no ve nada de la clínica', function (): void {
    clinicaConSoporte();
    $this->actingAs(personalDeSoporte());

    $this->getJson('/api/v1/branches')->assertForbidden();
    $this->getJson('/api/v1/audit/logs')->assertForbidden();
});

it('exige un motivo claro y limita la duración', function (): void {
    $clinica = clinicaConSoporte();
    $this->actingAs(personalDeSoporte());

    $this->postJson('/api/v1/platform/support-access', ['organization_id' => $clinica['organization']->id, 'reason' => 'urgente'])
        ->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->postJson('/api/v1/platform/support-access', ['organization_id' => $clinica['organization']->id, 'reason' => MOTIVO, 'minutes' => 600])
        ->assertUnprocessable()->assertJsonValidationErrors('minutes');
    $this->postJson('/api/v1/platform/support-access', ['organization_id' => '01HZZZZZZZZZZZZZZZZZZZZZZZ', 'reason' => MOTIVO])
        ->assertUnprocessable()->assertJsonValidationErrors('organization_id');
});

it('con el acceso abierto el soporte consulta la clínica, pero no modifica nada', function (): void {
    $clinica = clinicaConSoporte();
    $soporte = personalDeSoporte();
    $this->actingAs($soporte);

    $this->postJson('/api/v1/platform/support-access', ['organization_id' => $clinica['organization']->id, 'reason' => MOTIVO, 'minutes' => 30])
        ->assertCreated()->assertJsonPath('data.active', true);

    $this->getJson('/api/v1/branches')->assertOk()->assertJsonPath('data.0.code', 'PRINCIPAL');
    $this->getJson('/api/v1/catalogs/species')->assertOk();
    $this->postJson('/api/v1/catalogs/species', ['code' => 'alpaca', 'name' => 'Alpaca'])->assertForbidden();
    $this->postJson("/api/v1/branches/{$clinica['branch']->id}/areas", ['name' => 'X', 'code' => 'X', 'kind' => 'other'])->assertForbidden();
    $this->postJson('/api/v1/staff', [])->assertForbidden();

    $sesion = $this->getJson('/api/v1/auth/me')->assertOk()->json('data.support_access');
    expect($sesion['organization_id'])->toBe($clinica['organization']->id)
        ->and($sesion['organization_name'])->not->toBe('')
        ->and($sesion['reason'])->toBe(MOTIVO)
        ->and($sesion['id'])->toBeString();
});

it('solo ve la clínica del acceso, no otras', function (): void {
    $alfa = clinicaConSoporte();
    $beta = clinicaConSoporte('20987654321', 'beta');
    $this->actingAs(personalDeSoporte());
    $this->postJson('/api/v1/platform/support-access', ['organization_id' => $alfa['organization']->id, 'reason' => MOTIVO])->assertCreated();

    $codigos = collect($this->getJson('/api/v1/branches')->assertOk()->json('data'))->pluck('code')->all();
    expect($codigos)->toBe(['PRINCIPAL']);
    expect(DB::table('branches')->where('organization_id', $beta['organization']->id)->exists())->toBeTrue();
    $this->getJson("/api/v1/branches/{$beta['branch']->id}/areas")->assertNotFound();
});

it('la clínica se entera: alerta crítica en su bandeja, evento de seguridad y bitácora con el motivo', function (): void {
    $clinica = clinicaConSoporte();
    $soporte = personalDeSoporte();
    $this->actingAs($soporte)->postJson('/api/v1/platform/support-access', ['organization_id' => $clinica['organization']->id, 'reason' => MOTIVO])->assertCreated();

    $alerta = Alert::query()->withoutGlobalScopes()->where('organization_id', $clinica['organization']->id)->where('type', 'support_access.granted')->first();
    expect($alerta)->not->toBeNull()
        ->and($alerta->severity->value)->toBe('critical')
        ->and($alerta->recipient_role)->toBe('clinic_admin')
        ->and($alerta->body)->toContain('Ana de Soporte')->toContain('Ticket 4821');

    expect(DB::table('security_events')->where('type', 'support_access_granted')->where('organization_id', $clinica['organization']->id)->where('severity', 'critical')->exists())->toBeTrue();
    $registro = DB::table('audit_logs')->where('action', 'support_access.granted')->first();
    expect($registro->organization_id)->toBe($clinica['organization']->id)->and($registro->reason)->toBe(MOTIVO);
});

it('cada petición del soporte queda en el registro de accesos de la clínica', function (): void {
    $clinica = clinicaConSoporte();
    $this->actingAs(personalDeSoporte());
    $this->postJson('/api/v1/platform/support-access', ['organization_id' => $clinica['organization']->id, 'reason' => MOTIVO])->assertCreated();

    $this->getJson('/api/v1/branches')->assertOk();

    $acceso = DB::table('access_logs')->where('organization_id', $clinica['organization']->id)->where('resource_type', 'support_request')->where('resource_id', 'GET api/v1/branches')->first();
    expect($acceso)->not->toBeNull()->and($acceso->reason)->toBe(MOTIVO);
});

it('el acceso vence solo y el soporte vuelve a quedar sin acceso', function (): void {
    $clinica = clinicaConSoporte();
    $this->actingAs(personalDeSoporte());
    $this->postJson('/api/v1/platform/support-access', ['organization_id' => $clinica['organization']->id, 'reason' => MOTIVO, 'minutes' => 10])->assertCreated();
    $this->getJson('/api/v1/branches')->assertOk();

    $this->travel(11)->minutes();
    app()->forgetInstance(SupportAccess::class);

    $this->getJson('/api/v1/branches')->assertForbidden();
});

it('la administración de la clínica ve los accesos de soporte y puede revocarlos', function (): void {
    $clinica = clinicaConSoporte();
    $soporte = personalDeSoporte();
    $id = abrirAcceso($soporte, $clinica['organization']->id)->id;

    $this->actingAs($clinica['admin']);
    $lista = $this->getJson('/api/v1/support-access')->assertOk();
    expect($lista->json('data.0.support_user'))->toBe('Ana de Soporte')->and($lista->json('data.0.active'))->toBeTrue();

    $this->postJson("/api/v1/support-access/{$id}/revoke")->assertNoContent();
    expect(SupportAccessGrant::query()->find($id)->isActive())->toBeFalse()
        ->and(DB::table('audit_logs')->where('action', 'support_access.revoked')->exists())->toBeTrue();

    expect(app(SupportAccess::class)->activeFor($soporte))->toBeNull();
});

it('una clínica no revoca ni ve los accesos de otra', function (): void {
    $alfa = clinicaConSoporte();
    $beta = clinicaConSoporte('20987654321', 'beta');
    $id = abrirAcceso(personalDeSoporte(), $alfa['organization']->id)->id;

    $this->actingAs($beta['admin']);
    expect($this->getJson('/api/v1/support-access')->assertOk()->json('data'))->toBeEmpty();
    $this->postJson("/api/v1/support-access/{$id}/revoke")->assertNotFound();
});

it('solo la plataforma abre accesos de soporte', function (): void {
    $clinica = clinicaConSoporte();

    $this->actingAs($clinica['admin'])->postJson('/api/v1/platform/support-access', ['organization_id' => $clinica['organization']->id, 'reason' => MOTIVO])->assertForbidden();
});

it('no se acumulan dos accesos vigentes del mismo soporte', function (): void {
    $clinica = clinicaConSoporte();
    $this->actingAs(personalDeSoporte());
    $this->postJson('/api/v1/platform/support-access', ['organization_id' => $clinica['organization']->id, 'reason' => MOTIVO])->assertCreated();
    $this->postJson('/api/v1/platform/support-access', ['organization_id' => $clinica['organization']->id, 'reason' => MOTIVO])
        ->assertStatus(409)->assertJsonPath('code', 'support_access_active');
});

it('el soporte puede cerrar su propio acceso', function (): void {
    $clinica = clinicaConSoporte();
    $this->actingAs(personalDeSoporte());
    $id = $this->postJson('/api/v1/platform/support-access', ['organization_id' => $clinica['organization']->id, 'reason' => MOTIVO])->json('data.id');

    $this->deleteJson("/api/v1/platform/support-access/{$id}")->assertNoContent();
    app()->forgetInstance(SupportAccess::class);

    $this->getJson('/api/v1/platform/support-access')->assertOk()->assertJsonPath('data', null);
    $this->getJson('/api/v1/branches')->assertForbidden();
});
