<?php

use App\Models\User;
use App\Modules\Auth\Infrastructure\Notifications\ResetPasswordNotification;
use App\Modules\Organization\Application\Actions\OnboardOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

/** Clínica con administración, una veterinaria y un segundo administrador. */
function clinicaConUsuarios(string $ruc = '20123456786', string $prefijo = 'alfa'): array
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
        DB::table('user_branch_scopes')->insert([
            'user_id' => $user->id, 'organization_id' => $organizationId,
            'branch_id' => DB::table('branches')->where('organization_id', $organizationId)->value('id'),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $user;
    };

    return [
        ...$clinica,
        'vet' => $persona("vet@{$prefijo}.test", 'veterinarian'),
        'recepcion' => $persona("recepcion@{$prefijo}.test", 'receptionist'),
        'branchId' => DB::table('branches')->where('organization_id', $organizationId)->value('id'),
    ];
}

it('lista solo a los usuarios de la clínica, con sus roles', function (): void {
    $alfa = clinicaConUsuarios();
    clinicaConUsuarios('20987654321', 'beta');
    $this->actingAs($alfa['admin']);

    $emails = collect($this->getJson('/api/v1/users')->assertOk()->json('data'))->pluck('email');

    expect($emails)->toContain('admin@alfa.test', 'vet@alfa.test')->not->toContain('admin@beta.test');
});

it('crea un usuario, le asigna rol y sede y le envía el enlace para crear su contraseña', function (): void {
    Notification::fake();
    $clinica = clinicaConUsuarios();
    $this->actingAs($clinica['admin']);

    $respuesta = $this->postJson('/api/v1/users', [
        'name' => 'Marco Vargas', 'email' => 'marco@alfa.test', 'roles' => ['lab_technician'], 'branch_ids' => [$clinica['branchId']],
    ])->assertCreated()->assertJsonPath('data.roles', ['lab_technician'])->assertJsonPath('data.branch_ids', [$clinica['branchId']]);

    $nuevo = User::query()->where('email', 'marco@alfa.test')->firstOrFail();
    expect($nuevo->organization_id)->toBe($clinica['organization']->id)->and($nuevo->status)->toBe('active');
    Notification::assertSentTo($nuevo, ResetPasswordNotification::class);
    expect($respuesta->json('data'))->not->toHaveKey('password');
});

it('no repite correos ni acepta roles o sedes de otra clínica', function (): void {
    $alfa = clinicaConUsuarios();
    $beta = clinicaConUsuarios('20987654321', 'beta');
    $this->actingAs($alfa['admin']);
    $base = ['name' => 'Marco Vargas', 'email' => 'marco@alfa.test', 'roles' => ['lab_technician'], 'branch_ids' => [$alfa['branchId']]];

    $this->postJson('/api/v1/users', [...$base, 'email' => 'vet@alfa.test'])->assertUnprocessable()->assertJsonValidationErrors('email');
    $this->postJson('/api/v1/users', [...$base, 'roles' => ['rol_inexistente']])->assertUnprocessable()->assertJsonValidationErrors('roles.0');
    $this->postJson('/api/v1/users', [...$base, 'branch_ids' => [$beta['branchId']]])->assertUnprocessable()->assertJsonValidationErrors('branch_ids.0');
});

it('exige una sede salvo que el rol vea todas', function (): void {
    $clinica = clinicaConUsuarios();
    $this->actingAs($clinica['admin']);

    $this->postJson('/api/v1/users', ['name' => 'Marco Vargas', 'email' => 'marco@alfa.test', 'roles' => ['lab_technician'], 'branch_ids' => []])
        ->assertUnprocessable()->assertJsonValidationErrors('branch_ids');
    $this->postJson('/api/v1/users', ['name' => 'Elena Ríos', 'email' => 'elena@alfa.test', 'roles' => ['auditor'], 'branch_ids' => []])
        ->assertCreated();
});

it('cambiar el rol surte efecto de inmediato y queda auditado', function (): void {
    $clinica = clinicaConUsuarios();
    $this->actingAs($clinica['admin']);

    $this->putJson("/api/v1/users/{$clinica['recepcion']->id}", ['roles' => ['customer_service']])
        ->assertOk()->assertJsonPath('data.roles', ['customer_service']);

    expect($clinica['recepcion']->fresh()->getRoleNames()->all())->toBe(['customer_service']);
    expect(DB::table('security_events')->where('type', 'role_changed')->where('organization_id', $clinica['organization']->id)->exists())->toBeTrue();
});

it('nadie cambia sus propios roles ni sedes, pero sí su nombre', function (): void {
    $clinica = clinicaConUsuarios();
    $this->actingAs($clinica['admin']);
    $url = "/api/v1/users/{$clinica['admin']->id}";

    $this->putJson($url, ['roles' => ['receptionist']])->assertForbidden()->assertJsonPath('code', 'self_change');
    $this->putJson($url, ['branch_ids' => []])->assertForbidden()->assertJsonPath('code', 'self_change');
    $this->putJson($url, ['name' => 'Administradora General'])->assertOk()->assertJsonPath('data.name', 'Administradora General');
});

it('la clínica conserva siempre un administrador activo', function (): void {
    $clinica = clinicaConUsuarios();
    $segundo = User::query()->create([
        'name' => 'Segundo admin', 'email' => 'admin2@alfa.test', 'password' => 'secreto-123',
        'status' => User::STATUS_ACTIVE, 'organization_id' => $clinica['organization']->id,
    ]);
    $segundo->assignRole('clinic_admin');

    // El segundo administrador intenta quitarle el rol al primero: se puede, porque queda él.
    $this->actingAs($segundo)->putJson("/api/v1/users/{$clinica['admin']->id}", ['roles' => ['receptionist'], 'branch_ids' => [$clinica['branchId']]])->assertOk();

    // Ahora el primero ya no es administrador y el segundo es el último: nadie puede quitárselo.
    $this->actingAs($clinica['admin']->fresh());
    $this->assertSame(403, $this->postJson("/api/v1/users/{$segundo->id}/suspend", ['note' => 'Prueba'])->status());
});

it('suspender cierra las sesiones, borra los tokens y exige un motivo', function (): void {
    $clinica = clinicaConUsuarios();
    $this->actingAs($clinica['admin']);
    $vet = $clinica['vet'];
    DB::table('personal_access_tokens')->insert([
        'tokenable_type' => User::class, 'tokenable_id' => $vet->id, 'name' => 'movil', 'token' => hash('sha256', 'prueba'),
        'abilities' => '["*"]', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->postJson("/api/v1/users/{$vet->id}/suspend", [])->assertUnprocessable()->assertJsonValidationErrors('note');
    $this->postJson("/api/v1/users/{$vet->id}/suspend", ['note' => 'Licencia prolongada'])->assertOk()->assertJsonPath('data.status', 'suspended');

    expect($vet->fresh()->isActive())->toBeFalse()
        ->and(DB::table('personal_access_tokens')->where('tokenable_id', $vet->id)->count())->toBe(0);
    expect(DB::table('security_events')->where('type', 'user_suspended')->where('user_id', $vet->id)->exists())->toBeTrue();
    $this->postJson("/api/v1/users/{$vet->id}/suspend", ['note' => 'Otra vez'])->assertStatus(409)->assertJsonPath('code', 'user_already_suspended');

    $this->postJson("/api/v1/users/{$vet->id}/activate")->assertOk()->assertJsonPath('data.status', 'active');
    expect($vet->fresh()->isActive())->toBeTrue();
});

it('no se suspende a sí mismo', function (): void {
    $clinica = clinicaConUsuarios();
    $this->actingAs($clinica['admin']);

    $this->postJson("/api/v1/users/{$clinica['admin']->id}/suspend", ['note' => 'Prueba'])->assertForbidden()->assertJsonPath('code', 'self_change');
});

it('un usuario de otra clínica responde 404 al editarlo o suspenderlo', function (): void {
    $alfa = clinicaConUsuarios();
    $beta = clinicaConUsuarios('20987654321', 'beta');
    $this->actingAs($alfa['admin']);

    $this->putJson("/api/v1/users/{$beta['vet']->id}", ['name' => 'Intruso'])->assertNotFound();
    $this->postJson("/api/v1/users/{$beta['vet']->id}/suspend", ['note' => 'Prueba'])->assertNotFound();
    expect($beta['vet']->fresh()->name)->not->toBe('Intruso');
});

it('sin permiso de administración no se gestionan usuarios ni roles', function (): void {
    $clinica = clinicaConUsuarios();
    $this->actingAs($clinica['recepcion']);

    $this->getJson('/api/v1/users')->assertForbidden();
    $this->postJson('/api/v1/users', [])->assertForbidden();
    $this->getJson('/api/v1/roles')->assertForbidden();
    $this->putJson('/api/v1/roles/receptionist', ['permissions' => []])->assertForbidden();
});

it('lista los roles con sus permisos y cuántas personas los tienen', function (): void {
    $clinica = clinicaConUsuarios();
    $this->actingAs($clinica['admin']);

    $respuesta = $this->getJson('/api/v1/roles')->assertOk();
    $recepcion = collect($respuesta->json('data'))->firstWhere('name', 'receptionist');

    expect($recepcion['users_count'])->toBe(1)->and($recepcion['permissions'])->toContain('clients.client.view')
        ->and(collect($respuesta->json('data'))->firstWhere('name', 'clinic_admin')['locked'])->toBeTrue();
    expect($respuesta->json('meta.permissions'))->not->toContain('platform.plans.manage');
});

it('edita los permisos de un rol de la clínica sin afectar a otra', function (): void {
    $alfa = clinicaConUsuarios();
    $beta = clinicaConUsuarios('20987654321', 'beta');
    $this->actingAs($alfa['admin']);

    $this->putJson('/api/v1/roles/receptionist', ['permissions' => ['clients.client.view', 'patients.patient.view']])
        ->assertOk()->assertJsonPath('data.permissions', ['clients.client.view', 'patients.patient.view']);

    app(PermissionRegistrar::class)->setPermissionsTeamId($alfa['organization']->id);
    expect($alfa['recepcion']->fresh()->can('clients.client.create'))->toBeFalse();
    app(PermissionRegistrar::class)->setPermissionsTeamId($beta['organization']->id);
    $betaRol = Role::query()->where('organization_id', $beta['organization']->id)->where('name', 'receptionist')->firstOrFail();
    expect($betaRol->permissions->pluck('name'))->toContain('clients.client.create');
    expect(DB::table('security_events')->where('type', 'permissions_changed')->where('organization_id', $alfa['organization']->id)->exists())->toBeTrue();
});

it('el rol de administración está protegido y no se conceden permisos de plataforma', function (): void {
    $clinica = clinicaConUsuarios();
    $this->actingAs($clinica['admin']);

    $this->putJson('/api/v1/roles/clinic_admin', ['permissions' => []])->assertForbidden()->assertJsonPath('code', 'role_locked');
    $this->putJson('/api/v1/roles/receptionist', ['permissions' => ['platform.plans.manage']])->assertUnprocessable()->assertJsonValidationErrors('permissions.0');
    $this->putJson('/api/v1/roles/rol_ajeno', ['permissions' => []])->assertNotFound();
});

it('crea un perfil propio, vacío o copiando otro, y siempre con la bandeja y los catálogos', function (): void {
    $clinica = clinicaConUsuarios();
    $this->actingAs($clinica['admin']);

    $vacio = $this->postJson('/api/v1/roles', ['name' => '  Auxiliar   de farmacia '])->assertCreated()
        ->assertJsonPath('data.name', 'Auxiliar de farmacia')->assertJsonPath('data.custom', true)->assertJsonPath('data.users_count', 0);
    expect($vacio->json('data.permissions'))->toBe(['catalogs.catalog.view', 'tasks.inbox.view']);

    $copia = $this->postJson('/api/v1/roles', ['name' => 'Recepción extendida', 'copy_from' => 'receptionist'])->assertCreated();
    expect($copia->json('data.permissions'))->toContain('clients.client.view', 'tasks.inbox.view');

    $lista = collect($this->getJson('/api/v1/roles')->json('data'));
    expect($lista->firstWhere('name', 'receptionist')['custom'])->toBeFalse()
        ->and($lista->firstWhere('name', 'Auxiliar de farmacia')['custom'])->toBeTrue();
    expect(DB::table('audit_logs')->where('action', 'role.created')->where('organization_id', $clinica['organization']->id)->count())->toBe(2);
});

it('no acepta nombres repetidos, parecidos a un perfil base ni con símbolos', function (): void {
    $clinica = clinicaConUsuarios();
    $this->actingAs($clinica['admin']);

    $this->postJson('/api/v1/roles', ['name' => 'Auxiliar'])->assertCreated();
    $this->postJson('/api/v1/roles', ['name' => 'auxiliar'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->postJson('/api/v1/roles', ['name' => 'Receptionist'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->postJson('/api/v1/roles', ['name' => 'Rol <script>'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->postJson('/api/v1/roles', ['name' => 'ab'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->postJson('/api/v1/roles', ['name' => 'Copiado', 'copy_from' => 'clinic_admin'])->assertUnprocessable()->assertJsonValidationErrors('copy_from');
    $this->postJson('/api/v1/roles', ['name' => 'Copiado', 'copy_from' => 'rol_ajeno'])->assertNotFound();
});

it('renombra un perfil propio, pero no uno base', function (): void {
    $clinica = clinicaConUsuarios();
    $this->actingAs($clinica['admin']);
    $this->postJson('/api/v1/roles', ['name' => 'Auxiliar'])->assertCreated();

    $this->putJson('/api/v1/roles/Auxiliar', ['name' => 'Auxiliar clínico'])->assertOk()
        ->assertJsonPath('data.name', 'Auxiliar clínico')->assertJsonPath('data.permissions', ['catalogs.catalog.view', 'tasks.inbox.view']);
    $this->putJson('/api/v1/roles/receptionist', ['name' => 'Recepción'])->assertUnprocessable()->assertJsonPath('code', 'role_not_renamable');
    $this->putJson('/api/v1/roles/Auxiliar clínico', ['name' => 'Receptionist'])->assertUnprocessable()->assertJsonValidationErrors('name');
    expect(DB::table('audit_logs')->where('action', 'role.renamed')->count())->toBe(1);
});

it('un perfil propio conserva la bandeja y los catálogos aunque se desmarquen', function (): void {
    $clinica = clinicaConUsuarios();
    $this->actingAs($clinica['admin']);
    $this->postJson('/api/v1/roles', ['name' => 'Auxiliar'])->assertCreated();

    $this->putJson('/api/v1/roles/Auxiliar', ['permissions' => ['clients.client.view']])->assertOk()
        ->assertJsonPath('data.permissions', ['catalogs.catalog.view', 'clients.client.view', 'tasks.inbox.view']);
});

it('solo se borra un perfil propio y que nadie tenga', function (): void {
    $clinica = clinicaConUsuarios();
    $this->actingAs($clinica['admin']);
    $this->postJson('/api/v1/roles', ['name' => 'Auxiliar'])->assertCreated();
    $this->postJson('/api/v1/roles', ['name' => 'Pasante'])->assertCreated();
    $this->putJson("/api/v1/users/{$clinica['recepcion']->id}", ['roles' => ['Pasante'], 'branch_ids' => [$clinica['branchId']]])->assertOk();

    $this->deleteJson('/api/v1/roles/Pasante')->assertConflict()->assertJsonPath('code', 'role_in_use');
    $this->deleteJson('/api/v1/roles/receptionist')->assertForbidden();
    $this->deleteJson('/api/v1/roles/clinic_admin')->assertForbidden();
    $this->deleteJson('/api/v1/roles/Auxiliar')->assertNoContent();
    $this->deleteJson('/api/v1/roles/Auxiliar')->assertNotFound();
    expect(collect($this->getJson('/api/v1/roles')->json('data'))->pluck('name'))->not->toContain('Auxiliar')->toContain('Pasante');
    expect(DB::table('audit_logs')->where('action', 'role.deleted')->count())->toBe(1);
});

it('un perfil propio se puede asignar a un usuario y sus permisos le aplican', function (): void {
    $clinica = clinicaConUsuarios();
    $this->actingAs($clinica['admin']);
    $this->postJson('/api/v1/roles', ['name' => 'Solo clientes'])->assertCreated();
    $this->putJson('/api/v1/roles/Solo clientes', ['permissions' => ['clients.client.view']])->assertOk();
    $this->putJson("/api/v1/users/{$clinica['recepcion']->id}", ['roles' => ['Solo clientes'], 'branch_ids' => [$clinica['branchId']]])->assertOk();

    app(PermissionRegistrar::class)->setPermissionsTeamId($clinica['organization']->id);
    $recepcion = $clinica['recepcion']->fresh();
    expect($recepcion->can('clients.client.view'))->toBeTrue()->and($recepcion->can('clients.client.create'))->toBeFalse();
});

it('los perfiles propios de una clínica no existen en otra', function (): void {
    $alfa = clinicaConUsuarios();
    $beta = clinicaConUsuarios('20987654321', 'beta');
    $this->actingAs($alfa['admin']);
    $this->postJson('/api/v1/roles', ['name' => 'Auxiliar'])->assertCreated();

    $this->actingAs($beta['admin']);
    expect(collect($this->getJson('/api/v1/roles')->json('data'))->pluck('name'))->not->toContain('Auxiliar');
    $this->deleteJson('/api/v1/roles/Auxiliar')->assertNotFound();
    $this->postJson('/api/v1/roles', ['name' => 'Auxiliar'])->assertCreated();
});
