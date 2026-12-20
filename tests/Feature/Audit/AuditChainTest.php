<?php

use App\Core\Audit\AccessLogger;
use App\Core\Audit\AuditChainVerifier;
use App\Core\Audit\AuditLogger;
use App\Core\Audit\ChainHasher;
use App\Core\Audit\Models\AuditLog;
use App\Core\Audit\Models\SecurityEvent;
use App\Core\Audit\SecurityEventLogger;
use App\Core\Tenancy\Exceptions\TenantViolation;
use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Organization\Application\Actions\OnboardOrganization;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

function clinicaAuditada(string $ruc = '20123456786', string $correo = 'admin@clinica.test'): array
{
    return app(OnboardOrganization::class)->handle([
        'legal_name' => 'Clínica Demo S.A.C.', 'ruc' => $ruc,
        'branch_name' => 'Sede principal', 'branch_code' => 'PRINCIPAL',
        'admin_name' => 'Administrador', 'admin_email' => $correo, 'admin_password' => 'secreto-123',
    ]);
}

/** @return list<array<string, mixed>> */
function filasDeCadena(string $cadena): array
{
    return DB::table('audit_logs')->where('chain', $cadena)->orderBy('seq')->get()->map(fn ($f) => (array) $f)->all();
}

it('cada acción auditada agrega un registro encadenado al anterior (C17)', function (): void {
    $clinica = clinicaAuditada();
    $filas = filasDeCadena($clinica['organization']->id);

    expect($filas)->not->toBeEmpty()
        ->and($filas[0]['prev_hash'])->toBe(ChainHasher::GENESIS)
        ->and(array_column($filas, 'seq'))->toBe(range(1, count($filas)));

    foreach ($filas as $i => $fila) {
        expect($fila['hash'])->toBe(ChainHasher::hash($fila['prev_hash'], $fila));

        if ($i > 0) {
            expect($fila['prev_hash'])->toBe($filas[$i - 1]['hash']);
        }
    }

    expect(app(AuditChainVerifier::class)->verifyChain($clinica['organization']->id)->ok)->toBeTrue();
});

it('detecta un registro alterado, borrado, reordenado o un final recortado', function (): void {
    $clinica = clinicaAuditada();
    $filas = filasDeCadena($clinica['organization']->id);
    $cabeza = ['last_seq' => count($filas), 'last_hash' => end($filas)['hash']];

    expect(ChainHasher::verify($filas, $cabeza)->ok)->toBeTrue();

    $alterada = $filas;
    $alterada[2]['new_values'] = '{"name":"otro"}';
    $r = ChainHasher::verify($alterada, $cabeza);
    expect($r->ok)->toBeFalse()->and($r->brokenAtSeq)->toBe($alterada[2]['seq']);

    $sinUno = $filas;
    unset($sinUno[3]);
    $r = ChainHasher::verify(array_values($sinUno), $cabeza);
    expect($r->ok)->toBeFalse()->and($r->brokenAtSeq)->toBe(4);

    $reordenada = $filas;
    [$reordenada[1], $reordenada[2]] = [$reordenada[2], $reordenada[1]];
    expect(ChainHasher::verify($reordenada, $cabeza)->ok)->toBeFalse();

    $recortada = array_slice($filas, 0, -2);
    $r = ChainHasher::verify($recortada, $cabeza);
    expect($r->ok)->toBeFalse()->and($r->reason)->toContain('más corta');
});

it('la base de datos rechaza modificar o borrar las bitácoras (C17)', function (string $tabla): void {
    $clinica = clinicaAuditada();
    app(TenantContext::class)->runAs($clinica['organization']->id, function (): void {
        app(AccessLogger::class)->record(AccessLogger::VIEW, 'patient', '01ABC');
    });

    expect(DB::table($tabla)->count())->toBeGreaterThan(0);

    expect(fn () => DB::table($tabla)->update(['ip' => '1.2.3.4']))->toThrow(QueryException::class, 'solo inserción');
    expect(fn () => DB::table($tabla)->delete())->toThrow(QueryException::class, 'solo inserción');
})->with(['audit_logs', 'security_events', 'access_logs']);

it('los modelos de bitácora no se pueden crear, modificar ni borrar desde Eloquent', function (): void {
    $clinica = clinicaAuditada();

    app(TenantContext::class)->runAs($clinica['organization']->id, function (): void {
        $registro = AuditLog::query()->firstOrFail();

        expect(fn () => $registro->forceFill(['action' => 'x'])->save())->toThrow(LogicException::class);
        expect(fn () => $registro->delete())->toThrow(LogicException::class);
        expect(fn () => (new AuditLog)->forceFill(['action' => 'falso'])->save())->toThrow(LogicException::class);
    });
});

it('cada organización tiene su propia cadena y las acciones sin organización van a "platform"', function (): void {
    $a = clinicaAuditada('20123456786', 'a@clinica.test');
    $b = clinicaAuditada('20100070970', 'b@clinica.test');

    app(AuditLogger::class)->record('platform.test', new: ['x' => 1]);

    expect(filasDeCadena($a['organization']->id)[0]['seq'])->toBe(1)
        ->and(filasDeCadena($b['organization']->id)[0]['seq'])->toBe(1)
        ->and(filasDeCadena('platform'))->toHaveCount(1);

    $resultados = app(AuditChainVerifier::class)->verifyAll();
    expect($resultados)->toHaveKeys([$a['organization']->id, $b['organization']->id, 'platform'])
        ->and(collect($resultados)->every(fn ($r) => $r->ok))->toBeTrue();
});

it('Auditable guarda antes y después, y jamás la contraseña', function (): void {
    $clinica = clinicaAuditada();
    $id = $clinica['organization']->id;

    app(TenantContext::class)->runAs($id, function () use ($clinica): void {
        $clinica['branch']->update(['name' => 'Sede Miraflores']);
        $clinica['admin']->update(['password' => 'otra-clave-segura-1', 'name' => 'Admin Nuevo']);
    });

    $registros = DB::table('audit_logs')->where('chain', $id)->where('action', 'updated')->get();
    expect($registros)->not->toBeEmpty();

    $sede = $registros->firstWhere('auditable_id', $clinica['branch']->id);
    expect(json_decode($sede->old_values, true))->toBe(['name' => 'Sede principal'])
        ->and(json_decode($sede->new_values, true))->toBe(['name' => 'Sede Miraflores']);

    $usuario = $registros->firstWhere('auditable_id', $clinica['admin']->id);
    expect($usuario->new_values)->not->toContain('password')->not->toContain('otra-clave')
        ->and($usuario->old_values)->not->toContain('password');

    expect(DB::table('audit_logs')->where('chain', $id)->get()->pluck('new_values')->implode(''))->not->toContain('secreto-123');
});

it('un cambio que solo toca la contraseña no ensucia la bitácora (re-hash al iniciar sesión)', function (): void {
    $clinica = clinicaAuditada();
    $antes = DB::table('audit_logs')->count();

    $clinica['admin']->forceFill(['password' => 'nueva-clave-segura-9'])->save();

    expect(DB::table('audit_logs')->count())->toBe($antes);
});

it('el evento guarda IP, agente y request id de la petición, y el actor cuando lo hay', function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $clinica = clinicaAuditada();

    $this->withHeaders(['Origin' => 'http://spa.test', 'User-Agent' => 'PruebaAuditoria/1.0', 'X-Request-Id' => 'req-12345678'])
        ->postJson('/api/v1/auth/login', ['email' => 'admin@clinica.test', 'password' => 'secreto-123'])
        ->assertOk();

    $evento = DB::table('security_events')->where('type', 'login_succeeded')->first();

    expect($evento->user_agent)->toBe('PruebaAuditoria/1.0')
        ->and($evento->request_id)->toBe('req-12345678')
        ->and($evento->ip)->not->toBeNull()
        ->and($evento->user_id)->toBe($clinica['admin']->id)
        ->and($evento->organization_id)->toBe($clinica['organization']->id);
});

it('un cambio de rol deja registro de auditoría y evento de seguridad', function (): void {
    $clinica = clinicaAuditada();
    $id = $clinica['organization']->id;

    $usuario = app(TenantContext::class)->runAs($id, fn () => User::query()->create([
        'name' => 'Rita', 'email' => 'rita@clinica.test', 'password' => 'secreto-123',
        'status' => User::STATUS_ACTIVE, 'organization_id' => $id,
    ]));

    app(PermissionRegistrar::class)->setPermissionsTeamId($id);
    $usuario->assignRole('receptionist');
    $usuario->removeRole('receptionist');

    $acciones = DB::table('audit_logs')->where('chain', $id)->where('auditable_id', $usuario->id)->pluck('action')->all();
    expect($acciones)->toContain('role.attached')->toContain('role.detached');

    $evento = DB::table('security_events')->where('organization_id', $id)->where('type', 'role_changed')->latest('occurred_at')->first();
    expect($evento)->not->toBeNull()
        ->and($evento->severity)->toBe('warning')
        ->and(json_decode($evento->metadata, true)['roles'])->toBe(['receptionist']);
});

it('los inicios de sesión, fallos, bloqueos y cierres quedan como eventos de seguridad', function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $clinica = clinicaAuditada();
    $this->withHeader('Origin', 'http://spa.test');

    $this->postJson('/api/v1/auth/login', ['email' => 'admin@clinica.test', 'password' => 'incorrecta'])->assertStatus(422);
    $this->postJson('/api/v1/auth/login', ['email' => 'admin@clinica.test', 'password' => 'secreto-123'])->assertOk();
    $this->postJson('/api/v1/auth/logout')->assertNoContent();

    $tipos = DB::table('security_events')->where('organization_id', $clinica['organization']->id)->pluck('type')->all();
    expect($tipos)->toContain('login_failed')->toContain('login_succeeded')->toContain('logout');

    $fallo = DB::table('security_events')->where('type', 'login_failed')->first();
    expect($fallo->metadata)->not->toContain('admin@clinica.test')->and($fallo->metadata)->toContain('email_hash');
});

it('un fallo con cuenta inexistente queda registrado sin organización ni revelar nada al cliente', function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');

    $respuesta = $this->postJson('/api/v1/auth/login', ['email' => 'nadie@clinica.test', 'password' => 'x-clave-larga-1']);

    $respuesta->assertStatus(422)->assertJsonPath('errors.email.0', 'Las credenciales no son correctas.');
    expect(DB::table('security_events')->where('type', 'login_failed')->whereNull('organization_id')->count())->toBe(1);
});

it('el comando de verificación termina bien con cadenas íntegras', function (): void {
    clinicaAuditada();

    $this->artisan('vms:audit:verify')->assertSuccessful();
});

it('el registro de accesos exige una organización activa', function (): void {
    expect(fn () => app(AccessLogger::class)->record(AccessLogger::EXPORT, 'patient', '01ABC'))
        ->toThrow(TenantViolation::class);

    $clinica = clinicaAuditada();
    app(TenantContext::class)->runAs($clinica['organization']->id, function (): void {
        app(AccessLogger::class)->record(AccessLogger::DOWNLOAD, 'patient', '01ABC', 'Solicitud del propietario');
    });

    expect(DB::table('access_logs')->where('organization_id', $clinica['organization']->id)->value('action'))->toBe('download');
});

it('un evento de seguridad crítico y uno de plataforma no son visibles para una clínica', function (): void {
    $a = clinicaAuditada('20123456786', 'a@clinica.test');
    app(SecurityEventLogger::class)->record('platform_event');

    app(TenantContext::class)->runAs($a['organization']->id, function (): void {
        expect(SecurityEvent::query()->where('type', 'platform_event')->count())->toBe(0);
    });
});
