<?php

use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Organization\Application\Actions\OnboardOrganization;
use App\Modules\Staff\Models\Staff;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * C12: la baja de un colaborador revoca todos sus accesos sin borrar su autoría.
 */
beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

function clinicaParaBaja(): array
{
    $clinica = app(OnboardOrganization::class)->handle([
        'legal_name' => 'Clínica Baja S.A.C.', 'ruc' => '20123456786',
        'branch_name' => 'Sede principal', 'branch_code' => 'PRINCIPAL',
        'admin_name' => 'Administrador', 'admin_email' => 'admin@baja.test', 'admin_password' => 'secreto-123',
    ]);
    app(PermissionRegistrar::class)->setPermissionsTeamId($clinica['organization']->id);
    $vet = User::query()->create([
        'name' => 'Sofía', 'email' => 'vet@baja.test', 'password' => 'secreto-123',
        'status' => User::STATUS_ACTIVE, 'organization_id' => $clinica['organization']->id,
    ]);
    $vet->assignRole('veterinarian');
    $ficha = app(TenantContext::class)->runAs($clinica['organization']->id, fn () => Staff::query()->create([
        'user_id' => $vet->id, 'full_name' => 'Sofía Martínez', 'document_type' => 'dni', 'document_number' => '45678912',
    ]));

    return [...$clinica, 'vet' => $vet, 'ficha' => $ficha];
}

/** Inicia sesión como un navegador nuevo y devuelve su cookie de sesión. */
function sesionDe(string $email): string
{
    auth()->forgetGuards();
    app('session')->driver()->flush();
    $login = test()->withCredentials()->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'secreto-123'])->assertOk();

    return $login->getCookie(config('session.cookie'), decrypt: false)->getValue();
}

function conCookie(string $cookie)
{
    auth()->forgetGuards();
    app('session')->driver()->flush();

    return test()->withCredentials()->withUnencryptedCookie(config('session.cookie'), $cookie);
}

it('la baja cierra la sesión abierta, impide volver a entrar y conserva la autoría (C12)', function (): void {
    $clinica = clinicaParaBaja();
    $cookieVet = sesionDe('vet@baja.test');
    conCookie($cookieVet)->getJson('/api/v1/auth/me')->assertOk();

    // Algo que la veterinaria registró antes de la baja.
    app(TenantContext::class)->runAs($clinica['organization']->id, fn () => DB::table('test_documents')->insert([
        'id' => (string) str()->ulid(), 'organization_id' => $clinica['organization']->id, 'title' => 'Nota de Sofía',
        'status' => 'draft', 'lock_version' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]));
    $autoriaAntes = DB::table('audit_logs')->where('user_id', $clinica['vet']->id)->count();

    $cookieAdmin = sesionDe('admin@baja.test');
    conCookie($cookieAdmin)->postJson("/api/v1/staff/{$clinica['ficha']->id}/offboard", ['note' => 'Fin de contrato'])
        ->assertOk()->assertJsonPath('data.status', 'offboarded');

    conCookie($cookieVet)->getJson('/api/v1/branches')->assertUnauthorized();
    auth()->forgetGuards();
    app('session')->driver()->flush();
    $this->postJson('/api/v1/auth/login', ['email' => 'vet@baja.test', 'password' => 'secreto-123'])->assertUnprocessable();

    $vet = User::query()->find($clinica['vet']->id);
    expect($vet)->not->toBeNull()
        ->and($vet->status)->toBe(User::STATUS_SUSPENDED)
        ->and(DB::table('user_sessions')->where('user_id', $vet->id)->count())->toBe(0)
        ->and(DB::table('audit_logs')->where('user_id', $vet->id)->count())->toBeGreaterThanOrEqual($autoriaAntes)
        ->and(DB::table('audit_logs')->where('action', 'staff.offboarded')->where('reason', 'Fin de contrato')->exists())->toBeTrue()
        ->and(DB::table('security_events')->where('type', 'staff_offboarded')->exists())->toBeTrue();

    conCookie($cookieAdmin)->getJson('/api/v1/staff?status=offboarded')->assertOk()->assertJsonPath('data.0.full_name', 'Sofía Martínez');
});

it('no se da de baja dos veces ni a uno mismo, y exige motivo', function (): void {
    $clinica = clinicaParaBaja();
    $propia = app(TenantContext::class)->runAs($clinica['organization']->id, fn () => Staff::query()->create([
        'user_id' => $clinica['admin']->id, 'full_name' => 'Administrador', 'document_type' => 'dni', 'document_number' => '11112222',
    ]));
    $this->actingAs($clinica['admin']);

    $this->postJson("/api/v1/staff/{$clinica['ficha']->id}/offboard", [])->assertUnprocessable()->assertJsonValidationErrors('note');
    $this->postJson("/api/v1/staff/{$propia->id}/offboard", ['note' => 'Me voy'])->assertForbidden()->assertJsonPath('code', 'self_offboarding');
    $this->postJson("/api/v1/staff/{$clinica['ficha']->id}/offboard", ['note' => 'Fin de contrato'])->assertOk();
    $this->postJson("/api/v1/staff/{$clinica['ficha']->id}/offboard", ['note' => 'Otra vez'])->assertStatus(409)->assertJsonPath('code', 'staff_already_offboarded');
});
