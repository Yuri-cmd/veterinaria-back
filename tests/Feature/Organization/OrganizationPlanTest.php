<?php

use App\Models\User;
use App\Modules\Organization\Application\Actions\OnboardOrganization;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

function clinicaDePlan(string $plan, string $ruc, string $email): array
{
    $clinica = app(OnboardOrganization::class)->handle([
        'legal_name' => "Clínica {$plan} S.A.C.", 'ruc' => $ruc,
        'branch_name' => 'Sede principal', 'branch_code' => 'PRINCIPAL',
        'admin_name' => 'Administrador', 'admin_email' => $email, 'admin_password' => 'secreto-123',
        'plan' => $plan,
    ]);
    app(PermissionRegistrar::class)->setPermissionsTeamId($clinica['organization']->id);

    return $clinica;
}

it('la clínica ve su plan, su uso y el estado de cada módulo', function (): void {
    $clinica = clinicaDePlan('essential', '20123456786', 'a@plan.test');
    $this->actingAs($clinica['admin']);

    $data = $this->getJson('/api/v1/organization/plan')->assertOk()->json('data');

    expect($data['plan'])->toBe('essential')
        ->and($data['plan_label'])->toBe('Esencial')
        ->and($data['limits']['branches'])->toBe(['used' => 1, 'limit' => 1])
        ->and($data['limits']['users']['used'])->toBe(1)
        ->and($data['limits']['users']['limit'])->toBe(5);

    $estados = collect($data['modules'])->pluck('status', 'key');
    expect($estados['pharmacy'])->toBeIn(['active', 'none'])
        ->and($estados['ai_assistant'])->toBe('none');
});

it('un plan Integral no tiene límites', function (): void {
    $clinica = clinicaDePlan('complete', '20123456786', 'b@plan.test');
    $this->actingAs($clinica['admin']);

    $limits = $this->getJson('/api/v1/organization/plan')->assertOk()->json('data.limits');

    expect($limits['branches']['limit'])->toBeNull()->and($limits['users']['limit'])->toBeNull();
});

it('quien no puede ver la organización no ve el plan', function (): void {
    $clinica = clinicaDePlan('complete', '20123456786', 'c@plan.test');
    $sinPermiso = User::factory()->create(['organization_id' => $clinica['organization']->id, 'status' => 'active']);
    $this->actingAs($sinPermiso);

    $this->getJson('/api/v1/organization/plan')->assertForbidden();
});

it('la plataforma lista todas las clínicas con su plan y su uso; una clínica no puede', function (): void {
    $alfa = clinicaDePlan('essential', '20123456786', 'alfa@plan.test');
    clinicaDePlan('complete', '20100070970', 'beta@plan.test');

    $this->actingAs($alfa['admin']);
    $this->getJson('/api/v1/platform/organizations')->assertForbidden();

    $plataforma = User::factory()->create(['organization_id' => null, 'status' => 'active']);
    $plataforma->forceFill(['is_platform_admin' => true])->save();
    $this->actingAs($plataforma);

    $data = $this->getJson('/api/v1/platform/organizations')->assertOk()->json('data');

    expect($data)->toHaveCount(2)
        ->and(collect($data)->pluck('plan')->sort()->values()->all())->toBe(['complete', 'essential'])
        ->and(collect($data)->firstWhere('plan', 'essential')['branches'])->toBe(['used' => 1, 'limit' => 1]);
});

it('la sesión del personal de la plataforma lista sus permisos de plataforma y ninguno de clínica', function (): void {
    $plataforma = User::factory()->create(['organization_id' => null, 'status' => 'active']);
    $plataforma->forceFill(['is_platform_admin' => true])->save();
    $this->actingAs($plataforma);

    $session = $this->getJson('/api/v1/auth/me')->assertOk()->json('data');

    expect($session['permissions'])->toBe(['platform.organizations.manage', 'platform.plans.manage', 'platform.support.break_glass'])
        ->and($session['organization'])->toBeNull();
});
