<?php

use App\Core\Tasks\Alert;
use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Organization\Application\Actions\OnboardOrganization;
use App\Modules\Staff\Application\CredentialExpiryCheck;
use App\Modules\Staff\Models\Credential;
use App\Modules\Staff\Models\Staff;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

/** Clínica con administración, dirección médica, una veterinaria y recepción. */
function clinicaConPersonal(string $ruc = '20123456786', string $prefijo = 'alfa'): array
{
    $clinica = app(OnboardOrganization::class)->handle([
        'legal_name' => "Clínica {$prefijo} S.A.C.", 'ruc' => $ruc,
        'branch_name' => 'Sede principal', 'branch_code' => 'PRINCIPAL',
        'admin_name' => 'Administrador', 'admin_email' => "admin@{$prefijo}.test", 'admin_password' => 'secreto-123',
    ]);
    $organizationId = $clinica['organization']->id;
    app(PermissionRegistrar::class)->setPermissionsTeamId($organizationId);
    $persona = function (string $email, string $rol) use ($organizationId): User {
        $user = User::query()->create([
            'name' => ucfirst($rol), 'email' => $email, 'password' => 'secreto-123',
            'status' => User::STATUS_ACTIVE, 'organization_id' => $organizationId,
        ]);
        $user->assignRole($rol);

        return $user;
    };

    return [
        ...$clinica,
        'director' => $persona("director@{$prefijo}.test", 'medical_director'),
        'vet' => $persona("vet@{$prefijo}.test", 'veterinarian'),
        'recepcion' => $persona("recepcion@{$prefijo}.test", 'receptionist'),
    ];
}

function fichaDe(array $clinica, User $user, array $extra = []): Staff
{
    return app(TenantContext::class)->runAs($clinica['organization']->id, fn () => Staff::query()->create([
        'user_id' => $user->id, 'full_name' => 'Sofía Martínez', 'document_type' => 'dni', 'document_number' => '45678912',
        ...$extra,
    ]));
}

it('la administración registra personal con documento válido y especialidades del catálogo', function (): void {
    $clinica = clinicaConPersonal();
    $this->actingAs($clinica['admin']);

    $respuesta = $this->postJson('/api/v1/staff', [
        'full_name' => 'Sofía Martínez', 'document_type' => 'dni', 'document_number' => '45678912',
        'job_title' => 'Médica veterinaria', 'user_id' => $clinica['vet']->id, 'specialties' => ['dermatologia', 'cardiologia'],
    ])->assertCreated();

    expect($respuesta->json('data.specialties'))->toBe(['cardiologia', 'dermatologia'])
        ->and($respuesta->json('data.professional_credential_valid'))->toBeFalse();

    $this->postJson('/api/v1/staff', ['full_name' => 'Otro', 'document_type' => 'dni', 'document_number' => '123'])
        ->assertUnprocessable()->assertJsonValidationErrors('document_number');
    $this->postJson('/api/v1/staff', ['full_name' => 'Otro', 'document_type' => 'dni', 'document_number' => '11112222', 'specialties' => ['brujeria']])
        ->assertUnprocessable()->assertJsonValidationErrors('specialties');
    $this->postJson('/api/v1/staff', ['full_name' => 'Otro', 'document_type' => 'dni', 'document_number' => '11112222', 'user_id' => $clinica['vet']->id])
        ->assertUnprocessable()->assertJsonValidationErrors('user_id');
});

it('recepción no ve ni administra personal; el auditor solo lo ve', function (): void {
    $clinica = clinicaConPersonal();

    $this->actingAs($clinica['recepcion'])->getJson('/api/v1/staff')->assertForbidden();
    $this->postJson('/api/v1/staff', [])->assertForbidden();
});

it('la ficha de otra clínica no existe para esta', function (): void {
    $alfa = clinicaConPersonal();
    $beta = clinicaConPersonal('20987654321', 'beta');
    $ajena = fichaDe($beta, $beta['vet']);

    $this->actingAs($alfa['admin'])->getJson("/api/v1/staff/{$ajena->id}")->assertNotFound();
    $this->postJson("/api/v1/staff/{$ajena->id}/offboard", ['note' => 'Intento cruzado'])->assertNotFound();
});

it('editar usa bloqueo optimista', function (): void {
    $clinica = clinicaConPersonal();
    $ficha = fichaDe($clinica, $clinica['vet']);
    $this->actingAs($clinica['admin']);

    $this->putJson("/api/v1/staff/{$ficha->id}", ['job_title' => 'Jefa de consulta', 'lock_version' => 0])
        ->assertOk()->assertJsonPath('data.lock_version', 1);
    $this->putJson("/api/v1/staff/{$ficha->id}", ['job_title' => 'Otra', 'lock_version' => 0])
        ->assertStatus(409)->assertJsonPath('code', 'stale_record');
});

it('la administración registra la colegiatura y queda pendiente', function (): void {
    $clinica = clinicaConPersonal();
    $ficha = fichaDe($clinica, $clinica['vet']);

    $this->actingAs($clinica['admin'])
        ->postJson("/api/v1/staff/{$ficha->id}/credentials", ['number' => '12345', 'expires_at' => now()->addYear()->toDateString()])
        ->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.valid', false);
});

it('la veterinaria no puede verificar colegiaturas', function (): void {
    $clinica = clinicaConPersonal();
    $ficha = fichaDe($clinica, $clinica['recepcion']);
    $credencial = app(TenantContext::class)->runAs($clinica['organization']->id, fn () => $ficha->credentials()->create(['type' => 'cmvp', 'number' => '555']));

    $this->actingAs($clinica['vet'])->postJson("/api/v1/staff/{$ficha->id}/credentials/{$credencial->id}/verify", ['decision' => 'verified'])->assertForbidden();
});

it('la dirección médica verifica la colegiatura de otra persona y la habilita', function (): void {
    $clinica = clinicaConPersonal();
    $ficha = fichaDe($clinica, $clinica['vet']);
    $credencial = app(TenantContext::class)->runAs($clinica['organization']->id, fn () => $ficha->credentials()->create([
        'type' => 'cmvp', 'number' => '12345', 'expires_at' => now()->addYear()->toDateString(),
    ]));
    $this->actingAs($clinica['director']);

    $this->postJson("/api/v1/staff/{$ficha->id}/credentials/{$credencial->id}/verify", ['decision' => 'rejected'])
        ->assertUnprocessable()->assertJsonValidationErrors('note');
    $this->postJson("/api/v1/staff/{$ficha->id}/credentials/{$credencial->id}/verify", ['decision' => 'verified'])
        ->assertOk()->assertJsonPath('data.valid', true);
    $this->getJson("/api/v1/staff/{$ficha->id}")->assertJsonPath('data.professional_credential_valid', true);

    expect(DB::table('audit_logs')->where('action', 'credential.verified')->exists())->toBeTrue();
});

it('nadie verifica su propia colegiatura', function (): void {
    $clinica = clinicaConPersonal();
    $ficha = fichaDe($clinica, $clinica['director']);
    $credencial = app(TenantContext::class)->runAs($clinica['organization']->id, fn () => $ficha->credentials()->create(['type' => 'cmvp', 'number' => '999']));

    $this->actingAs($clinica['director'])->postJson("/api/v1/staff/{$ficha->id}/credentials/{$credencial->id}/verify", ['decision' => 'verified'])
        ->assertForbidden()->assertJsonPath('code', 'self_verification');
});

it('una colegiatura vencida no habilita atribuciones profesionales', function (): void {
    $clinica = clinicaConPersonal();
    $ficha = fichaDe($clinica, $clinica['vet']);

    app(TenantContext::class)->runAs($clinica['organization']->id, function () use ($ficha): void {
        $credencial = $ficha->credentials()->create(['type' => 'cmvp', 'number' => '777', 'expires_at' => now()->subDay()->toDateString()]);
        $credencial->status = Credential::STATUS_VERIFIED;
        $credencial->save();

        expect($ficha->refresh()->hasValidProfessionalCredential())->toBeFalse();
    });
});

it('alerta en la bandeja las colegiaturas por vencer y vencidas, sin duplicar', function (): void {
    $clinica = clinicaConPersonal();
    $ficha = fichaDe($clinica, $clinica['vet']);

    app(TenantContext::class)->runAs($clinica['organization']->id, function () use ($ficha): void {
        foreach (['111' => now()->addDays(10), '222' => now()->subDays(2), '333' => now()->addDays(90)] as $numero => $vence) {
            $credencial = $ficha->credentials()->create(['type' => 'cmvp', 'number' => (string) $numero, 'expires_at' => $vence->toDateString()]);
            $credencial->status = Credential::STATUS_VERIFIED;
            $credencial->save();
        }
    });

    app(CredentialExpiryCheck::class)->run();
    app(CredentialExpiryCheck::class)->run();
    app(TenantContext::class)->clear();

    $alertas = Alert::query()->withoutGlobalScopes()->get();
    expect($alertas)->toHaveCount(4)
        ->and($alertas->where('type', 'credential.expired')->first()?->severity->value)->toBe('critical')
        ->and($alertas->where('type', 'credential.expiring')->pluck('recipient_role')->filter()->values()->all())->toBe(['clinic_admin'])
        ->and($alertas->where('recipient_user_id', $clinica['vet']->id))->toHaveCount(2);

    $this->artisan('vms:credentials:check')->assertSuccessful();
});

it('no se elimina una especialidad asignada a alguien', function (): void {
    $clinica = clinicaConPersonal();
    $this->actingAs($clinica['admin']);
    $this->postJson('/api/v1/catalogs/specialty', ['code' => 'acupuntura', 'name' => 'Acupuntura'])->assertCreated();
    $this->postJson('/api/v1/staff', [
        'full_name' => 'Luis Paz', 'document_type' => 'dni', 'document_number' => '11112222', 'specialties' => ['acupuntura'],
    ])->assertCreated();

    $this->deleteJson('/api/v1/catalogs/specialty/acupuntura')->assertStatus(409)->assertJsonPath('code', 'catalog_item_in_use');
});

it('la ficha muestra con qué usuario de acceso está vinculada', function (): void {
    $c = clinicaConPersonal();
    $ficha = fichaDe($c, $c['vet']);
    $this->actingAs($c['admin']);

    $this->getJson("/api/v1/staff/{$ficha->id}")->assertOk()
        ->assertJsonPath('data.user.email', $c['vet']->email)
        ->assertJsonPath('data.user.name', $c['vet']->name)
        ->assertJsonMissingPath('data.user.password');
    $lista = $this->getJson('/api/v1/staff?status=active')->assertOk()->json('data');
    expect($lista[0]['user']['email'])->toBe($c['vet']->email);
});

it('ofrece para vincular solo usuarios activos de la clínica que aún no tienen ficha', function (): void {
    $c = clinicaConPersonal();
    fichaDe($c, $c['vet']);
    $suspendido = User::query()->create([
        'name' => 'Suspendido', 'email' => 'susp@alfa.test', 'password' => 'secreto-123',
        'status' => User::STATUS_SUSPENDED, 'organization_id' => $c['organization']->id,
    ]);
    $this->actingAs($c['admin']);

    $correos = collect($this->getJson('/api/v1/staff/linkable-users')->assertOk()->json('data'))->pluck('email')->all();

    expect($correos)->toContain($c['recepcion']->email, $c['director']->email, $c['admin']->email)
        ->not->toContain($c['vet']->email)
        ->not->toContain($suspendido->email);
    $this->getJson('/api/v1/staff/linkable-users')->assertOk()->assertJsonMissingPath('data.0.password');
});

it('vincula y desvincula un usuario de acceso desde la ficha', function (): void {
    $c = clinicaConPersonal();
    $this->actingAs($c['admin']);
    $ficha = $this->postJson('/api/v1/staff', ['full_name' => 'Rosa Quispe', 'document_type' => 'dni', 'document_number' => '45678913'])
        ->assertCreated()->assertJsonPath('data.user', null)->json('data');

    $vinculada = $this->putJson("/api/v1/staff/{$ficha['id']}", ['user_id' => $c['recepcion']->id, 'lock_version' => 0])
        ->assertOk()->assertJsonPath('data.user.email', $c['recepcion']->email)->json('data');

    $this->putJson("/api/v1/staff/{$ficha['id']}", ['user_id' => null, 'lock_version' => $vinculada['lock_version']])
        ->assertOk()->assertJsonPath('data.user', null);
});

it('un usuario no se vincula a dos fichas, ni suspendido, ni a una persona dada de baja', function (): void {
    $c = clinicaConPersonal();
    fichaDe($c, $c['vet']);
    $suspendido = User::query()->create([
        'name' => 'Suspendido', 'email' => 'susp@alfa.test', 'password' => 'secreto-123',
        'status' => User::STATUS_SUSPENDED, 'organization_id' => $c['organization']->id,
    ]);
    $this->actingAs($c['admin']);
    $otra = $this->postJson('/api/v1/staff', ['full_name' => 'Otra Persona', 'document_type' => 'dni', 'document_number' => '45678914'])->json('data');

    $this->putJson("/api/v1/staff/{$otra['id']}", ['user_id' => $c['vet']->id, 'lock_version' => 0])
        ->assertUnprocessable()->assertJsonValidationErrors('user_id');
    $this->putJson("/api/v1/staff/{$otra['id']}", ['user_id' => $suspendido->id, 'lock_version' => 0])
        ->assertUnprocessable()->assertJsonValidationErrors('user_id');

    $this->postJson("/api/v1/staff/{$otra['id']}/offboard", ['note' => 'Renuncia voluntaria'])->assertOk();
    $baja = Staff::query()->withoutGlobalScopes()->whereKey($otra['id'])->first();
    $this->putJson("/api/v1/staff/{$otra['id']}", ['user_id' => $c['recepcion']->id, 'lock_version' => $baja->lock_version])
        ->assertUnprocessable()->assertJsonValidationErrors('user_id');
});

it('solo quien administra el personal consulta los usuarios vinculables', function (): void {
    $c = clinicaConPersonal();

    $this->actingAs($c['recepcion'])->getJson('/api/v1/staff/linkable-users')->assertForbidden();
});
