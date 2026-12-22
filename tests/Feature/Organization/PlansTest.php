<?php

use App\Core\Features\ApplyPlan;
use App\Core\Features\PlanLimits;
use App\Core\Http\ApiProblem;
use App\Models\User;
use App\Modules\Organization\Application\Actions\OnboardOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\PermissionRegistrar;

/**
 * R5 / C18: un módulo no contratado responde 403 en la API aunque se llame directo; uno desactivado queda en solo
 * lectura y sus datos no se borran.
 */
beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');

    // Rutas de un módulo de laboratorio ficticio, protegidas como lo estarán las reales.
    Route::middleware(['api', 'auth:sanctum', 'tenant', 'feature:laboratory'])->prefix('api/v1/_lab')->group(function (): void {
        Route::get('orders', fn () => response()->json(['data' => []]));
        Route::post('orders', fn () => response()->json(['data' => ['ok' => true]], 201));
    });
});

function clinicaConPlan(string $plan): array
{
    $clinica = app(OnboardOrganization::class)->handle([
        'legal_name' => 'Clínica Plan S.A.C.', 'ruc' => '20123456786',
        'branch_name' => 'Sede principal', 'branch_code' => 'PRINCIPAL',
        'admin_name' => 'Administrador', 'admin_email' => 'admin@plan.test', 'admin_password' => 'secreto-123',
        'plan' => $plan,
    ]);
    app(PermissionRegistrar::class)->setPermissionsTeamId($clinica['organization']->id);

    return $clinica;
}

it('un módulo no contratado responde 403 aunque se llame directo a la API (C18)', function (): void {
    $clinica = clinicaConPlan('essential');
    $this->actingAs($clinica['admin']);

    $this->getJson('/api/v1/_lab/orders')->assertForbidden()->assertJsonPath('code', 'feature_not_contracted')->assertJsonPath('feature', 'laboratory');
    $this->postJson('/api/v1/_lab/orders')->assertForbidden()->assertJsonPath('code', 'feature_not_contracted');
});

it('con el módulo contratado se usa normalmente', function (): void {
    $clinica = clinicaConPlan('professional');
    $this->actingAs($clinica['admin']);

    $this->getJson('/api/v1/_lab/orders')->assertOk();
    $this->postJson('/api/v1/_lab/orders')->assertCreated();
});

it('al bajar de plan el módulo queda en solo lectura, sin borrar nada', function (): void {
    $clinica = clinicaConPlan('professional');
    app(ApplyPlan::class)->handle($clinica['organization']->id, 'essential');
    $this->actingAs($clinica['admin']);

    $this->getJson('/api/v1/_lab/orders')->assertOk();
    $this->postJson('/api/v1/_lab/orders')->assertForbidden()->assertJsonPath('code', 'feature_read_only');

    expect(DB::table('organization_features')->where('organization_id', $clinica['organization']->id)->where('feature', 'laboratory')->value('enabled'))->toBe(0);
});

it('/me informa los módulos activos y los de solo lectura', function (): void {
    $clinica = clinicaConPlan('professional');
    app(ApplyPlan::class)->setFeature($clinica['organization']->id, 'imaging', false);
    $this->actingAs($clinica['admin']);

    $me = $this->getJson('/api/v1/auth/me')->assertOk();
    expect($me->json('data.features'))->toContain('laboratory')->not->toContain('imaging')->not->toContain('grooming')
        ->and($me->json('data.features_read_only'))->toBe(['imaging']);
});

it('los cambios de plan quedan en la bitácora de la clínica', function (): void {
    $clinica = clinicaConPlan('essential');
    app(ApplyPlan::class)->handle($clinica['organization']->id, 'complete');

    $registro = DB::table('audit_logs')->where('action', 'organization.plan.changed')->latest('seq')->first();
    expect($registro)->not->toBeNull()->and($registro->organization_id)->toBe($clinica['organization']->id);
});

it('los límites del plan impiden agregar más sedes o usuarios de los contratados', function (): void {
    $clinica = clinicaConPlan('essential');
    $limits = app(PlanLimits::class);
    $organizationId = $clinica['organization']->id;

    expect(fn () => $limits->assertCanAdd('branches', $organizationId))->toThrow(ApiProblem::class, 'hasta 1 sedes');

    foreach (range(1, 3) as $n) {
        User::query()->create(['name' => "U{$n}", 'email' => "u{$n}@plan.test", 'password' => 'secreto-123', 'organization_id' => $organizationId]);
    }
    $limits->assertCanAdd('users', $organizationId);
    User::query()->create(['name' => 'U4', 'email' => 'u4@plan.test', 'password' => 'secreto-123', 'organization_id' => $organizationId]);
    expect(fn () => $limits->assertCanAdd('users', $organizationId))->toThrow(ApiProblem::class);

    app(ApplyPlan::class)->handle($organizationId, 'complete');
    $limits->assertCanAdd('branches', $organizationId);
});

it('solo el personal de la plataforma cambia planes', function (): void {
    $clinica = clinicaConPlan('essential');
    $organizationId = $clinica['organization']->id;

    $this->actingAs($clinica['admin'])->putJson("/api/v1/platform/organizations/{$organizationId}/plan", ['plan' => 'complete'])->assertForbidden();
});

it('el personal de la plataforma asigna un plan y activa módulos sueltos', function (): void {
    $clinica = clinicaConPlan('essential');
    $organizationId = $clinica['organization']->id;
    $soporte = User::query()->create(['name' => 'Soporte', 'email' => 'soporte@vms.test', 'password' => 'secreto-123']);
    $soporte->forceFill(['is_platform_admin' => true])->save();
    $this->actingAs($soporte);

    $this->getJson('/api/v1/platform/plans')->assertOk()->assertJsonFragment(['key' => 'professional', 'label' => 'Profesional']);
    $this->putJson("/api/v1/platform/organizations/{$organizationId}/plan", ['plan' => 'professional'])
        ->assertOk()->assertJsonPath('data.plan', 'professional')->assertJsonPath('data.limits.max_branches', 3);
    $this->putJson("/api/v1/platform/organizations/{$organizationId}/features", ['feature' => 'grooming', 'enabled' => true])
        ->assertOk()->assertJsonFragment(['enabled' => ['billing', 'client_portal', 'grooming', 'hospitalization', 'imaging', 'laboratory', 'notifications', 'pharmacy', 'reports', 'surgery']]);
    $this->putJson("/api/v1/platform/organizations/{$organizationId}/plan", ['plan' => 'gold'])->assertUnprocessable();
});
