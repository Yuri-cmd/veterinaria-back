<?php

use App\Models\User;
use App\Modules\Auth\Infrastructure\Notifications\ResetPasswordNotification;
use App\Modules\Organization\Application\Actions\OnboardOrganization;
use App\Modules\Organization\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

function soporte(): User
{
    return User::query()->forceCreate([
        'name' => 'Soporte', 'email' => 'soporte@vms.test', 'password' => 'secreto-123',
        'status' => User::STATUS_ACTIVE, 'is_platform_admin' => true,
    ]);
}

function altaValida(array $override = []): array
{
    return [
        'legal_name' => 'Veterinaria Nueva S.A.C.', 'trade_name' => 'Vet Nueva', 'ruc' => '20100070970',
        'branch_name' => 'Sede Miraflores', 'admin_name' => 'Ana Torres', 'admin_email' => 'Ana@Nueva.test', 'plan' => 'professional',
        ...$override,
    ];
}

it('el soporte da de alta una clínica con su sede, su administrador y sus roles base', function (): void {
    Notification::fake();
    $this->actingAs(soporte());

    $respuesta = $this->postJson('/api/v1/platform/organizations', altaValida())->assertCreated()
        ->assertJsonPath('data.name', 'Vet Nueva')->assertJsonPath('data.admin_email', 'ana@nueva.test');
    $organizationId = $respuesta->json('data.id');

    $clinica = Organization::query()->findOrFail($organizationId);
    expect($clinica->getAttribute('plan'))->toBe('professional');
    expect(DB::table('branches')->where('organization_id', $organizationId)->pluck('name', 'code')->all())->toBe(['SEDE-MIRAFLORES' => 'Sede Miraflores']);
    expect(DB::table('roles')->where('organization_id', $organizationId)->where('name', 'clinic_admin')->exists())->toBeTrue();

    $admin = User::query()->where('email', 'ana@nueva.test')->firstOrFail();
    app(PermissionRegistrar::class)->setPermissionsTeamId($organizationId);
    expect($admin->organization_id)->toBe($organizationId)->and($admin->hasRole('clinic_admin'))->toBeTrue();
    Notification::assertSentTo($admin, ResetPasswordNotification::class);
    expect(DB::table('audit_logs')->where('action', 'organization.created')->where('organization_id', $organizationId)->exists())->toBeTrue();
});

it('el administrador nuevo no tiene una contraseña conocida y recibe el enlace para crear la suya', function (): void {
    Notification::fake();
    $this->actingAs(soporte());
    $this->postJson('/api/v1/platform/organizations', altaValida())->assertCreated();

    $admin = User::query()->where('email', 'ana@nueva.test')->firstOrFail();
    expect(password_verify('secreto-123', $admin->password))->toBeFalse();
    Notification::assertSentToTimes($admin, ResetPasswordNotification::class, 1);
});

it('valida el RUC, no repite RUC ni correo y exige un plan conocido', function (): void {
    $this->actingAs(soporte());
    $this->postJson('/api/v1/platform/organizations', altaValida())->assertCreated();

    $this->postJson('/api/v1/platform/organizations', altaValida(['ruc' => '20100070971']))->assertUnprocessable()->assertJsonValidationErrors('ruc');
    $this->postJson('/api/v1/platform/organizations', altaValida(['admin_email' => 'otro@nueva.test']))->assertUnprocessable()
        ->assertJsonPath('errors.ruc.0', 'Ya hay una clínica registrada con ese RUC.');
    $this->postJson('/api/v1/platform/organizations', altaValida(['ruc' => '20512528458']))->assertUnprocessable()
        ->assertJsonPath('errors.admin_email.0', 'Ese correo ya tiene una cuenta. Usa otro para el administrador.');
    $this->postJson('/api/v1/platform/organizations', altaValida(['ruc' => '20512528458', 'admin_email' => 'x@y.test', 'plan' => 'inventado']))
        ->assertUnprocessable()->assertJsonValidationErrors('plan');
    expect(Organization::query()->count())->toBe(1);
});

it('un alta que falla no deja una clínica a medias', function (): void {
    $this->actingAs(soporte());
    $this->postJson('/api/v1/platform/organizations', altaValida(['admin_email' => 'sin-formato']))->assertUnprocessable();

    expect(Organization::query()->count())->toBe(0)->and(DB::table('branches')->count())->toBe(0);
});

it('solo el personal de la plataforma da de alta clínicas', function (): void {
    $this->postJson('/api/v1/platform/organizations', altaValida())->assertUnauthorized();

    $clinica = app(OnboardOrganization::class)->handle([
        'legal_name' => 'Clínica Alfa', 'ruc' => '20512528458', 'branch_name' => 'Sede', 'branch_code' => 'S',
        'admin_name' => 'Admin', 'admin_email' => 'admin@alfa.test', 'admin_password' => 'secreto-123',
    ]);
    $this->actingAs($clinica['admin']);
    $this->postJson('/api/v1/platform/organizations', altaValida(['ruc' => '20100070970']))->assertForbidden();
});
