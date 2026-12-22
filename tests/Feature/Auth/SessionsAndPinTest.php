<?php

use App\Models\User;
use App\Modules\Auth\Application\Sessions\DeviceLabel;
use App\Modules\Auth\Models\UserSession;
use App\Modules\Organization\Application\Actions\OnboardOrganization;
use App\Modules\Organization\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Pest\Support\HigherOrderTapProxy;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

const UA_CHROME_WINDOWS = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';
const UA_SAFARI_IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';

/** Clínica con su administrador y la contraseña conocida. */
function sesionClinica(string $ruc = '20123456786', string $prefijo = 'alfa'): array
{
    return app(OnboardOrganization::class)->handle([
        'legal_name' => "Clínica {$prefijo} S.A.C.", 'ruc' => $ruc,
        'branch_name' => 'Sede principal', 'branch_code' => 'PRINCIPAL',
        'admin_name' => 'Administrador', 'admin_email' => "admin@{$prefijo}.test", 'admin_password' => 'secreto-123',
    ]);
}

function sesionUsuario(User $admin, string $rol, string $email): User
{
    $user = User::query()->create([
        'name' => 'Persona '.$rol, 'email' => $email, 'password' => 'secreto-123',
        'status' => User::STATUS_ACTIVE, 'organization_id' => $admin->organization_id,
    ]);
    app(PermissionRegistrar::class)->setPermissionsTeamId($admin->organization_id);
    $user->assignRole($rol);

    return $user;
}

/** Inicia sesión como lo haría un dispositivo y devuelve su cookie para seguir usándola. */
function abrirSesion(string $email, string $agente = UA_CHROME_WINDOWS, string $clave = 'secreto-123'): string
{
    auth()->forgetGuards();
    app('session')->driver()->flush();
    // Un dispositivo nuevo no trae la cookie de otro: el cliente de pruebas conserva las anteriores y hay que olvidarlas.
    $caso = test();
    $caso = $caso instanceof HigherOrderTapProxy ? $caso->target : $caso;
    foreach (['unencryptedCookies', 'defaultCookies'] as $propiedad) {
        (new ReflectionProperty($caso, $propiedad))->setValue($caso, []);
    }
    $login = test()->withHeader('User-Agent', $agente)->postJson('/api/v1/auth/login', ['email' => $email, 'password' => $clave])->assertOk();

    return $login->getCookie(config('session.cookie'), decrypt: false)->getValue();
}

/**
 * Petición hecha desde el dispositivo dueño de esa cookie. Cada petición real arranca sin estado en memoria; en las
 * pruebas el guard y el almacén de sesión son los mismos objetos entre peticiones, así que se vacían para que una
 * petición no herede los datos de la anterior, y las cookies solo viajan en JSON con withCredentials().
 */
function como(string $cookie)
{
    auth()->forgetGuards();
    app('session')->driver()->flush();

    return test()->withCredentials()->withUnencryptedCookie(config('session.cookie'), $cookie);
}

function eventos(string $tipo)
{
    return DB::table('security_events')->where('type', $tipo);
}

// ───────────────────────── Sesiones activas ─────────────────────────

it('lista las sesiones propias, marca la actual y describe el dispositivo', function (): void {
    ['admin' => $admin] = sesionClinica();
    $a = abrirSesion($admin->email, UA_CHROME_WINDOWS);
    como($a)->getJson('/api/v1/auth/me')->assertOk();
    $b = abrirSesion($admin->email, UA_SAFARI_IPHONE);
    como($b)->getJson('/api/v1/auth/me')->assertOk();

    $lista = como($a)->getJson('/api/v1/auth/sessions')->assertOk()->json('data');

    expect($lista)->toHaveCount(2);
    expect(collect($lista)->where('current', true))->toHaveCount(1);
    expect(collect($lista)->pluck('device')->sort()->values()->all())->toBe(['Chrome en Windows', 'Safari en iOS']);
    expect($lista[0])->toHaveKeys(['id', 'current', 'device', 'ip', 'started_at', 'last_seen_at']);
});

it('no expone el id real de la sesión: se guarda cifrado y se busca por su huella', function (): void {
    ['admin' => $admin] = sesionClinica();
    $a = abrirSesion($admin->email);
    como($a)->getJson('/api/v1/auth/me')->assertOk();

    $fila = DB::table('user_sessions')->first();
    $lista = como($a)->getJson('/api/v1/auth/sessions')->json('data');

    expect($fila->session_hash)->toHaveLength(64);
    expect($fila->session_token)->not->toBe($fila->session_hash);
    expect(UserSession::query()->first()?->sessionId())->not->toBe('');
    expect(json_encode($lista))->not->toContain($fila->session_hash)->not->toContain($fila->session_token);
});

it('cerrar otra sesión pide la contraseña, la destruye en el servidor y queda registrado', function (): void {
    ['admin' => $admin] = sesionClinica();
    $a = abrirSesion($admin->email);
    como($a)->getJson('/api/v1/auth/me')->assertOk();
    $b = abrirSesion($admin->email, UA_SAFARI_IPHONE);
    como($b)->getJson('/api/v1/auth/me')->assertOk();
    $idDeB = collect(como($a)->getJson('/api/v1/auth/sessions')->json('data'))->firstWhere('device', 'Safari en iOS')['id'];

    como($a)->postJson("/api/v1/auth/sessions/{$idDeB}/revoke", ['password' => 'incorrecta'])->assertUnprocessable()->assertJsonValidationErrors('password');
    como($b)->getJson('/api/v1/auth/me')->assertOk();

    como($a)->postJson("/api/v1/auth/sessions/{$idDeB}/revoke", ['password' => 'secreto-123'])->assertNoContent();

    como($b)->getJson('/api/v1/auth/me')->assertUnauthorized();
    como($a)->getJson('/api/v1/auth/me')->assertOk();
    expect(eventos('session_revoked')->count())->toBe(1);
    expect(json_encode(eventos('session_revoked')->first()))->toContain('Safari en iOS');
});

it('no se puede cerrar la sesión actual desde la lista', function (): void {
    ['admin' => $admin] = sesionClinica();
    $a = abrirSesion($admin->email);
    como($a)->getJson('/api/v1/auth/me')->assertOk();
    $actual = como($a)->getJson('/api/v1/auth/sessions')->json('data.0.id');

    como($a)->postJson("/api/v1/auth/sessions/{$actual}/revoke", ['password' => 'secreto-123'])->assertUnprocessable()->assertJsonValidationErrors('session');
    como($a)->getJson('/api/v1/auth/me')->assertOk();
});

it('nadie puede ver ni cerrar las sesiones de otra persona', function (): void {
    ['admin' => $admin] = sesionClinica();
    $otra = sesionUsuario($admin, 'receptionist', 'rosa@alfa.test');
    $a = abrirSesion($admin->email);
    como($a)->getJson('/api/v1/auth/me')->assertOk();
    $r = abrirSesion($otra->email);
    como($r)->getJson('/api/v1/auth/me')->assertOk();
    $idDeRosa = UserSession::query()->where('user_id', $otra->id)->value('id');

    expect(como($a)->getJson('/api/v1/auth/sessions')->json('data'))->toHaveCount(1);
    como($a)->postJson("/api/v1/auth/sessions/{$idDeRosa}/revoke", ['password' => 'secreto-123'])->assertNotFound();
    como($r)->getJson('/api/v1/auth/me')->assertOk();
});

it('cerrar las demás sesiones deja solo la actual', function (): void {
    ['admin' => $admin] = sesionClinica();
    $a = abrirSesion($admin->email);
    como($a)->getJson('/api/v1/auth/me')->assertOk();
    $otras = [abrirSesion($admin->email), abrirSesion($admin->email, UA_SAFARI_IPHONE)];
    foreach ($otras as $cookie) {
        como($cookie)->getJson('/api/v1/auth/me')->assertOk();
    }

    como($a)->postJson('/api/v1/auth/sessions/revoke-others', ['password' => 'mala'])->assertUnprocessable();
    como($a)->postJson('/api/v1/auth/sessions/revoke-others', ['password' => 'secreto-123'])->assertOk()->assertJsonPath('data.revoked', 2);

    foreach ($otras as $cookie) {
        como($cookie)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }
    como($a)->getJson('/api/v1/auth/me')->assertOk();
    expect(como($a)->getJson('/api/v1/auth/sessions')->json('data'))->toHaveCount(1);
});

it('cerrar sesión borra su registro', function (): void {
    ['admin' => $admin] = sesionClinica();
    $a = abrirSesion($admin->email);
    como($a)->getJson('/api/v1/auth/me')->assertOk();
    expect(UserSession::query()->count())->toBe(1);

    como($a)->postJson('/api/v1/auth/logout')->assertNoContent();

    expect(UserSession::query()->count())->toBe(0);
});

it('restablecer la contraseña cierra todas las sesiones y las quita del registro', function (): void {
    ['admin' => $admin] = sesionClinica();
    $a = abrirSesion($admin->email);
    como($a)->getJson('/api/v1/auth/me')->assertOk();
    $b = abrirSesion($admin->email);
    como($b)->getJson('/api/v1/auth/me')->assertOk();
    $token = Password::broker()->createToken($admin);

    auth()->forgetGuards();
    $this->postJson('/api/v1/auth/reset-password', [
        'token' => $token, 'email' => $admin->email, 'password' => 'clave-nueva-2026', 'password_confirmation' => 'clave-nueva-2026',
    ])->assertOk();

    como($a)->getJson('/api/v1/auth/me')->assertUnauthorized();
    como($b)->getJson('/api/v1/auth/me')->assertUnauthorized();
    expect(UserSession::query()->count())->toBe(0);
});

it('la limpieza quita del registro las sesiones que ya no existen y conserva las activas', function (): void {
    ['admin' => $admin] = sesionClinica();
    $viva = abrirSesion($admin->email);
    como($viva)->getJson('/api/v1/auth/me')->assertOk();
    UserSession::query()->create([
        'user_id' => $admin->id, 'session_hash' => hash('sha256', 'fantasma'), 'session_token' => 'fantasma',
        'ip_address' => '10.0.0.1', 'user_agent' => 'x', 'created_at' => now(), 'last_seen_at' => now(),
    ]);
    UserSession::query()->update(['last_seen_at' => now()->subHours(5)]);

    $this->artisan('vms:sessions:prune')->assertSuccessful();

    expect(UserSession::query()->count())->toBe(1);
    como($viva)->getJson('/api/v1/auth/me')->assertOk();
});

it('las rutas de sesiones, bloqueo y PIN exigen sesión', function (): void {
    $this->getJson('/api/v1/auth/sessions')->assertUnauthorized();
    $this->postJson('/api/v1/auth/sessions/x/revoke', ['password' => 'x'])->assertUnauthorized();
    $this->postJson('/api/v1/auth/sessions/revoke-others', ['password' => 'x'])->assertUnauthorized();
    $this->postJson('/api/v1/auth/lock')->assertUnauthorized();
    $this->postJson('/api/v1/auth/unlock', ['pin' => '135790'])->assertUnauthorized();
    $this->getJson('/api/v1/auth/pin')->assertUnauthorized();
    $this->postJson('/api/v1/auth/pin', [])->assertUnauthorized();
});

// ───────────────────────── PIN ─────────────────────────

it('define el PIN pidiendo la contraseña y lo guarda solo como hash', function (): void {
    ['admin' => $admin] = sesionClinica();
    $a = abrirSesion($admin->email);

    como($a)->postJson('/api/v1/auth/pin', ['password' => 'mala', 'pin' => '135790', 'pin_confirmation' => '135790'])->assertUnprocessable()->assertJsonValidationErrors('password');
    expect($admin->fresh()->hasPin())->toBeFalse();

    como($a)->postJson('/api/v1/auth/pin', ['password' => 'secreto-123', 'pin' => '135790', 'pin_confirmation' => '135790'])
        ->assertOk()->assertJsonPath('data.enabled', true);

    $guardado = (string) DB::table('users')->where('id', $admin->id)->value('pin_hash');
    expect($guardado)->not->toBe('135790')->and(Hash::check('135790', $guardado))->toBeTrue();
    como($a)->getJson('/api/v1/auth/pin')->assertOk()->assertJsonPath('data.enabled', true);
});

it('rechaza PIN triviales, de otra longitud o que no coinciden', function (string $pin, string $confirmacion): void {
    ['admin' => $admin] = sesionClinica();
    $a = abrirSesion($admin->email);

    como($a)->postJson('/api/v1/auth/pin', ['password' => 'secreto-123', 'pin' => $pin, 'pin_confirmation' => $confirmacion])
        ->assertUnprocessable()->assertJsonValidationErrors('pin');
    expect($admin->fresh()->hasPin())->toBeFalse();
})->with([
    'repetido' => ['111111', '111111'],
    'secuencia ascendente' => ['123456', '123456'],
    'secuencia descendente' => ['654321', '654321'],
    'muy corto' => ['13579', '13579'],
    'muy largo' => ['1357902', '1357902'],
    'con letras' => ['13a790', '13a790'],
    'no coinciden' => ['135790', '135791'],
]);

it('el PIN y su hash nunca llegan a la sesión, a la bitácora ni a los eventos de seguridad', function (): void {
    ['admin' => $admin] = sesionClinica();
    $a = abrirSesion($admin->email);
    como($a)->postJson('/api/v1/auth/pin', ['password' => 'secreto-123', 'pin' => '135790', 'pin_confirmation' => '135790'])->assertOk();
    $hash = (string) DB::table('users')->where('id', $admin->id)->value('pin_hash');

    $me = como($a)->getJson('/api/v1/auth/me')->assertOk();
    $texto = json_encode([$me->json(), DB::table('audit_logs')->get(), DB::table('security_events')->get()]);

    expect($texto)->not->toContain('135790')->not->toContain($hash)->not->toContain('pin_hash');
    expect($me->json('data.security.pin_enabled'))->toBeTrue();
    expect(eventos('pin_set')->count())->toBe(1);
});

it('quitar el PIN pide la contraseña', function (): void {
    ['admin' => $admin] = sesionClinica();
    $a = abrirSesion($admin->email);
    como($a)->postJson('/api/v1/auth/pin', ['password' => 'secreto-123', 'pin' => '135790', 'pin_confirmation' => '135790'])->assertOk();

    como($a)->postJson('/api/v1/auth/pin/remove', ['password' => 'mala'])->assertUnprocessable();
    expect($admin->fresh()->hasPin())->toBeTrue();

    como($a)->postJson('/api/v1/auth/pin/remove', ['password' => 'secreto-123'])->assertNoContent();
    expect($admin->fresh()->hasPin())->toBeFalse();
    expect(eventos('pin_removed')->count())->toBe(1);
});

// ───────────────────────── Bloqueo de pantalla ─────────────────────────

function sesionConPin(): array
{
    ['admin' => $admin] = sesionClinica();
    $cookie = abrirSesion($admin->email);
    como($cookie)->postJson('/api/v1/auth/pin', ['password' => 'secreto-123', 'pin' => '135790', 'pin_confirmation' => '135790'])->assertOk();

    return [$admin, $cookie];
}

it('con la pantalla bloqueada solo se puede ver la sesión, desbloquear o salir', function (): void {
    [, $a] = sesionConPin();

    como($a)->postJson('/api/v1/auth/lock')->assertNoContent();

    como($a)->getJson('/api/v1/branches')->assertStatus(423)->assertJsonPath('code', 'session_locked');
    como($a)->getJson('/api/v1/auth/sessions')->assertStatus(423);
    como($a)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.security.locked', true);
});

it('el PIN correcto desbloquea y devuelve el acceso', function (): void {
    [, $a] = sesionConPin();
    como($a)->postJson('/api/v1/auth/lock')->assertNoContent();

    como($a)->postJson('/api/v1/auth/unlock', ['pin' => '135790'])->assertOk()->assertJsonPath('data.method', 'pin');

    como($a)->getJson('/api/v1/branches')->assertOk();
    como($a)->getJson('/api/v1/auth/me')->assertJsonPath('data.security.locked', false);
    expect(eventos('session_locked')->count())->toBe(1);
    expect(eventos('session_unlocked')->count())->toBe(1);
});

it('un PIN incorrecto no desbloquea y 5 errores bloquean el PIN, pero la contraseña sigue sirviendo', function (): void {
    [, $a] = sesionConPin();
    como($a)->postJson('/api/v1/auth/lock')->assertNoContent();

    for ($i = 0; $i < 5; $i++) {
        como($a)->postJson('/api/v1/auth/unlock', ['pin' => '246802'])->assertUnprocessable()->assertJsonValidationErrors('pin');
    }

    $bloqueado = como($a)->postJson('/api/v1/auth/unlock', ['pin' => '135790'])->assertStatus(429);
    expect((int) $bloqueado->headers->get('Retry-After'))->toBeGreaterThan(0);
    como($a)->getJson('/api/v1/branches')->assertStatus(423);
    expect(eventos('pin_locked')->count())->toBe(1);
    expect(eventos('unlock_failed')->count())->toBe(5);

    como($a)->postJson('/api/v1/auth/unlock', ['password' => 'secreto-123'])->assertOk()->assertJsonPath('data.method', 'password');
    como($a)->getJson('/api/v1/branches')->assertOk();
});

it('la contraseña incorrecta tampoco desbloquea y sin PIN configurado el PIN no sirve', function (): void {
    ['admin' => $admin] = sesionClinica();
    $a = abrirSesion($admin->email);
    como($a)->postJson('/api/v1/auth/lock')->assertNoContent();

    como($a)->postJson('/api/v1/auth/unlock', ['password' => 'mala'])->assertUnprocessable()->assertJsonValidationErrors('password');
    como($a)->postJson('/api/v1/auth/unlock', ['pin' => '135790'])->assertUnprocessable()->assertJsonValidationErrors('pin');
    como($a)->postJson('/api/v1/auth/unlock', [])->assertUnprocessable();
    como($a)->getJson('/api/v1/branches')->assertStatus(423);
});

it('el bloqueo de una sesión no afecta a las demás sesiones del usuario', function (): void {
    ['admin' => $admin] = sesionClinica();
    $a = abrirSesion($admin->email);
    $b = abrirSesion($admin->email);

    como($a)->postJson('/api/v1/auth/lock')->assertNoContent();

    como($a)->getJson('/api/v1/branches')->assertStatus(423);
    como($b)->getJson('/api/v1/branches')->assertOk();
});

it('quien inicia sesión sobre una pantalla bloqueada no hereda el bloqueo', function (): void {
    ['admin' => $admin] = sesionClinica();
    $otra = sesionUsuario($admin, 'receptionist', 'rosa@alfa.test');
    $a = abrirSesion($admin->email);
    como($a)->postJson('/api/v1/auth/lock')->assertNoContent();

    auth()->forgetGuards();
    $login = como($a)->postJson('/api/v1/auth/login', ['email' => $otra->email, 'password' => 'secreto-123'])->assertOk();
    $cookie = $login->getCookie(config('session.cookie'), decrypt: false)->getValue();

    como($cookie)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $otra->id)->assertJsonPath('data.security.locked', false);
});

// ───────────────────────── Inactividad ─────────────────────────

it('el servidor bloquea la sesión tras la inactividad de la organización', function (): void {
    ['admin' => $admin, 'organization' => $org] = sesionClinica();
    $org->forceFill(['idle_lock_minutes' => 1])->save();
    $a = abrirSesion($admin->email);
    como($a)->getJson('/api/v1/branches')->assertOk();

    $this->travel(2)->minutes();

    como($a)->getJson('/api/v1/branches')->assertStatus(423)->assertJsonPath('code', 'session_locked');
    expect(json_encode(eventos('session_locked')->first()))->toContain('idle');
});

it('actuar mantiene la sesión viva, pero consultar /auth/me no cuenta como actividad', function (): void {
    ['admin' => $admin, 'organization' => $org] = sesionClinica();
    $org->forceFill(['idle_lock_minutes' => 2])->save();
    $a = abrirSesion($admin->email);

    // Actividad real cada minuto: nunca llega a 2 minutos sin actuar.
    for ($i = 0; $i < 4; $i++) {
        $this->travel(1)->minutes();
        como($a)->getJson('/api/v1/branches')->assertOk();
    }

    // Solo se consulta /auth/me cada 40 s: pasados 2 minutos sin actuar, la sesión se bloquea igualmente.
    for ($i = 0; $i < 4; $i++) {
        $this->travel(40)->seconds();
        $estado = como($a)->getJson('/api/v1/auth/me')->assertOk()->json('data.security.locked');
    }

    expect($estado)->toBeTrue();
    como($a)->getJson('/api/v1/branches')->assertStatus(423);
});

it('con 0 minutos no hay bloqueo por inactividad', function (): void {
    ['admin' => $admin, 'organization' => $org] = sesionClinica();
    $org->forceFill(['idle_lock_minutes' => 0])->save();
    $a = abrirSesion($admin->email);
    como($a)->getJson('/api/v1/branches')->assertOk();

    $this->travel(100)->minutes(); // más que cualquier bloqueo, menos que la vida de la sesión (120 min)

    como($a)->getJson('/api/v1/branches')->assertOk();
});

it('/auth/me informa del PIN, de los minutos de inactividad y del bloqueo', function (): void {
    ['admin' => $admin] = sesionClinica();
    $a = abrirSesion($admin->email);

    como($a)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.security', ['pin_enabled' => false, 'idle_lock_minutes' => 15, 'locked' => false]);
});

// ───────────────────────── Ajuste por organización ─────────────────────────

it('el administrador fija los minutos de inactividad y queda en la bitácora', function (): void {
    ['admin' => $admin, 'organization' => $org] = sesionClinica();
    $a = abrirSesion($admin->email);

    como($a)->putJson('/api/v1/organization/security', ['idle_lock_minutes' => 30])->assertOk()->assertJsonPath('data.idle_lock_minutes', 30);

    expect($org->fresh()->idleLockMinutes())->toBe(30);
    como($a)->getJson('/api/v1/auth/me')->assertJsonPath('data.security.idle_lock_minutes', 30);
    expect(DB::table('audit_logs')->where('auditable_type', Organization::class)->where('auditable_id', $org->id)->where('new_values', 'like', '%idle_lock_minutes%')->exists())->toBeTrue();
});

it('valida el rango de minutos y exige permiso de administración', function (): void {
    ['admin' => $admin] = sesionClinica();
    $recepcion = sesionUsuario($admin, 'receptionist', 'rosa@alfa.test');
    $a = abrirSesion($admin->email);
    $r = abrirSesion($recepcion->email);

    foreach ([-1, 481, 'abc', null] as $invalido) {
        como($a)->putJson('/api/v1/organization/security', ['idle_lock_minutes' => $invalido])->assertUnprocessable();
    }
    como($r)->putJson('/api/v1/organization/security', ['idle_lock_minutes' => 30])->assertForbidden();
});

it('cada clínica tiene su propio ajuste de inactividad', function (): void {
    ['admin' => $adminA] = sesionClinica('20123456786', 'alfa');
    ['admin' => $adminB] = sesionClinica('20100070970', 'beta');
    $a = abrirSesion($adminA->email);
    $b = abrirSesion($adminB->email);

    como($a)->putJson('/api/v1/organization/security', ['idle_lock_minutes' => 45])->assertOk();

    como($b)->getJson('/api/v1/auth/me')->assertJsonPath('data.security.idle_lock_minutes', 15);
});

// ───────────────────────── Utilidades ─────────────────────────

it('describe el dispositivo a partir del User-Agent', function (?string $agente, string $esperado): void {
    expect(DeviceLabel::from($agente))->toBe($esperado);
})->with([
    'Chrome en Windows' => [UA_CHROME_WINDOWS, 'Chrome en Windows'],
    'Safari en iPhone' => [UA_SAFARI_IPHONE, 'Safari en iOS'],
    'Edge' => ['Mozilla/5.0 (Windows NT 10.0) Chrome/131.0 Safari/537.36 Edg/131.0', 'Edge en Windows'],
    'Firefox en Linux' => ['Mozilla/5.0 (X11; Linux x86_64; rv:130.0) Gecko/20100101 Firefox/130.0', 'Firefox en Linux'],
    'Chrome en Android' => ['Mozilla/5.0 (Linux; Android 14) Chrome/131.0 Mobile Safari/537.36', 'Chrome en Android'],
    'Safari en Mac' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 Version/17.0 Safari/605.1.15', 'Safari en macOS'],
    'vacío' => ['', 'Dispositivo desconocido'],
    'nulo' => [null, 'Dispositivo desconocido'],
]);

it('un dispositivo aparece en la lista desde que inicia sesión, sin esperar a otra petición', function (): void {
    ['admin' => $admin] = sesionClinica();

    abrirSesion($admin->email);

    expect(UserSession::query()->where('user_id', $admin->id)->count())->toBe(1);
});
