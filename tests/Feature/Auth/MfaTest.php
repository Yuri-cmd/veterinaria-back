<?php

use App\Models\User;
use App\Modules\Auth\Application\Actions\BeginMfaSetup;
use App\Modules\Auth\Application\Actions\ConfirmMfaSetup;
use App\Modules\Auth\Application\Mfa\TotpService;
use App\Modules\Organization\Application\Actions\OnboardOrganization;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

/** Clínica con su administrador (rol sensible) y la contraseña conocida. */
function mfaClinica(string $ruc = '20123456786', string $prefijo = 'alfa'): array
{
    $clinica = app(OnboardOrganization::class)->handle([
        'legal_name' => "Clínica {$prefijo} S.A.C.", 'ruc' => $ruc,
        'branch_name' => 'Sede principal', 'branch_code' => 'PRINCIPAL',
        'admin_name' => 'Administrador', 'admin_email' => "admin@{$prefijo}.test", 'admin_password' => 'secreto-123',
    ]);

    return $clinica;
}

function mfaUsuarioConRol(User $admin, string $rol, string $email): User
{
    $user = User::query()->create([
        'name' => 'Persona '.$rol, 'email' => $email, 'password' => 'secreto-123',
        'status' => User::STATUS_ACTIVE, 'organization_id' => $admin->organization_id,
    ]);
    app(PermissionRegistrar::class)->setPermissionsTeamId($admin->organization_id);
    $user->assignRole($rol);

    return $user;
}

/** Activa MFA como lo haría el usuario y devuelve el secreto y los códigos de recuperación. */
function mfaActivar(User $user): array
{
    $secret = app(BeginMfaSetup::class)->handle($user)['secret'];
    $codes = app(ConfirmMfaSetup::class)->handle($user, app(TotpService::class)->codeAt($secret));

    return ['secret' => $secret, 'codes' => $codes];
}

/** Código válido y posterior al que se usó al activar (el de activación queda gastado). */
function mfaCodigoNuevo(string $secret, int $paso = 1): string
{
    return app(TotpService::class)->codeAt($secret, $paso);
}

function mfaPendiente(User $user, bool $recordar = false, ?int $vence = null): array
{
    return ['mfa.pending' => ['user_id' => $user->id, 'remember' => $recordar, 'expires_at' => $vence ?? now()->addMinutes(5)->getTimestamp()]];
}

it('el alta de MFA exige la contraseña y entrega un secreto cifrado en la base', function (): void {
    $admin = mfaClinica()['admin'];

    $this->actingAs($admin)->postJson('/api/v1/auth/mfa/setup', ['password' => 'incorrecta'])
        ->assertStatus(422)->assertJsonPath('errors.password.0', 'La contraseña no es correcta.');

    $respuesta = $this->actingAs($admin)->postJson('/api/v1/auth/mfa/setup', ['password' => 'secreto-123'])->assertOk();
    $secreto = $respuesta->json('data.secret');

    expect($secreto)->toHaveLength(32)
        ->and($respuesta->json('data.otpauth_uri'))->toStartWith('otpauth://totp/')
        ->and($respuesta->json('data.otpauth_uri'))->toContain('issuer=VMS')
        ->and(DB::table('users')->where('id', $admin->id)->value('mfa_secret'))->not->toBe($secreto)
        ->and($admin->fresh()->hasMfaEnabled())->toBeFalse();
});

it('confirmar con un código incorrecto no activa MFA; con el correcto la activa y entrega los códigos de recuperación', function (): void {
    $admin = mfaClinica()['admin'];
    $secreto = $this->actingAs($admin)->postJson('/api/v1/auth/mfa/setup', ['password' => 'secreto-123'])->json('data.secret');

    $this->actingAs($admin)->postJson('/api/v1/auth/mfa/confirm', ['code' => '000000'])->assertStatus(422)->assertJsonPath('errors.code.0', 'El código no es correcto.');
    expect($admin->fresh()->hasMfaEnabled())->toBeFalse();

    $codigos = $this->actingAs($admin)->postJson('/api/v1/auth/mfa/confirm', ['code' => app(TotpService::class)->codeAt($secreto)])
        ->assertOk()->json('data.recovery_codes');

    expect($codigos)->toHaveCount(10)
        ->and($codigos[0])->toMatch('/^[a-z0-9]{5}-[a-z0-9]{5}$/')
        ->and($admin->fresh()->hasMfaEnabled())->toBeTrue();

    // En la base solo hay huellas: ningún código en claro.
    $crudo = (string) DB::table('users')->where('id', $admin->id)->value('mfa_recovery_codes');
    foreach ($codigos as $codigo) {
        expect($crudo)->not->toContain($codigo);
    }

    $this->actingAs($admin)->postJson('/api/v1/auth/mfa/setup', ['password' => 'secreto-123'])
        ->assertStatus(409)->assertJsonPath('code', 'mfa_already_enabled');
});

it('con MFA, la contraseña correcta no inicia sesión: pide el segundo factor', function (): void {
    $admin = mfaClinica()['admin'];
    mfaActivar($admin);

    $this->postJson('/api/v1/auth/login', ['email' => 'admin@alfa.test', 'password' => 'secreto-123'])
        ->assertStatus(202)->assertExactJson(['mfa_required' => true])
        ->assertSessionHas('mfa.pending.user_id', $admin->id);

    $this->assertGuest('web');
    expect(DB::table('security_events')->where('type', 'login_mfa_required')->count())->toBe(1)
        ->and(DB::table('security_events')->where('type', 'login_succeeded')->count())->toBe(0);
});

it('el código del autenticador completa el inicio de sesión y no se puede reutilizar', function (): void {
    $admin = mfaClinica()['admin'];
    $mfa = mfaActivar($admin);
    $codigo = mfaCodigoNuevo($mfa['secret']);

    $this->withSession(mfaPendiente($admin))->postJson('/api/v1/auth/mfa/challenge', ['code' => $codigo])
        ->assertOk()->assertJsonPath('data.email', 'admin@alfa.test')->assertJsonPath('data.mfa.enabled', true);
    $this->assertAuthenticatedAs($admin, 'web');

    // El mismo código, en otra sesión que acaba de pasar la contraseña, ya está gastado (reproducción).
    auth()->guard('web')->logout();
    $this->withSession(mfaPendiente($admin))->postJson('/api/v1/auth/mfa/challenge', ['code' => $codigo])
        ->assertStatus(422)->assertJsonPath('errors.code.0', 'El código no es correcto.');
    $this->assertGuest('web');

    expect(DB::table('security_events')->where('type', 'login_succeeded')->count())->toBe(1)
        ->and((string) DB::table('security_events')->where('type', 'login_succeeded')->value('metadata'))->toContain('"mfa":"totp"');
});

it('un código incorrecto no inicia sesión y tras 5 intentos bloquea incluso el código bueno', function (): void {
    $admin = mfaClinica()['admin'];
    $mfa = mfaActivar($admin);

    foreach (range(1, 5) as $i) {
        $this->withSession(mfaPendiente($admin))->postJson('/api/v1/auth/mfa/challenge', ['code' => '111111'])->assertStatus(422);
    }

    $this->withSession(mfaPendiente($admin))->postJson('/api/v1/auth/mfa/challenge', ['code' => mfaCodigoNuevo($mfa['secret'])])
        ->assertStatus(429)->assertHeader('Retry-After');
    $this->assertGuest('web');
    expect(DB::table('security_events')->where('type', 'mfa_challenge_failed')->count())->toBe(5);
});

it('sin contraseña previa o con el paso vencido no se puede usar el segundo factor', function (): void {
    $admin = mfaClinica()['admin'];
    $mfa = mfaActivar($admin);
    $codigo = mfaCodigoNuevo($mfa['secret']);

    $this->postJson('/api/v1/auth/mfa/challenge', ['code' => $codigo])
        ->assertStatus(422)->assertJsonPath('errors.code.0', 'La verificación venció. Inicia sesión de nuevo.');

    $this->withSession(mfaPendiente($admin, vence: now()->subSecond()->getTimestamp()))->postJson('/api/v1/auth/mfa/challenge', ['code' => $codigo])
        ->assertStatus(422);

    $this->assertGuest('web');
});

it('un código de recuperación inicia sesión una sola vez y queda registrado', function (): void {
    $admin = mfaClinica()['admin'];
    $codigos = mfaActivar($admin)['codes'];

    $this->withSession(mfaPendiente($admin))->postJson('/api/v1/auth/mfa/challenge', ['code' => strtoupper($codigos[0])])->assertOk();
    $this->assertAuthenticatedAs($admin, 'web');

    auth()->guard('web')->logout();
    $this->withSession(mfaPendiente($admin))->postJson('/api/v1/auth/mfa/challenge', ['code' => $codigos[0]])->assertStatus(422);

    expect($admin->fresh()->mfaRecoveryCodeHashes())->toHaveCount(9)
        ->and((string) DB::table('security_events')->where('type', 'mfa_recovery_used')->value('metadata'))->toContain('"remaining":9');
});

it('desactivar MFA pide contraseña y código; después el inicio de sesión es normal', function (): void {
    $clinica = mfaClinica();
    $recepcion = mfaUsuarioConRol($clinica['admin'], 'receptionist', 'recepcion@alfa.test');
    $mfa = mfaActivar($recepcion);

    $this->actingAs($recepcion)->postJson('/api/v1/auth/mfa/disable', ['password' => 'incorrecta', 'code' => mfaCodigoNuevo($mfa['secret'])])->assertStatus(422);
    $this->actingAs($recepcion)->postJson('/api/v1/auth/mfa/disable', ['password' => 'secreto-123', 'code' => '000000'])->assertStatus(422);
    expect($recepcion->fresh()->hasMfaEnabled())->toBeTrue();

    $this->actingAs($recepcion)->postJson('/api/v1/auth/mfa/disable', ['password' => 'secreto-123', 'code' => mfaCodigoNuevo($mfa['secret'])])->assertNoContent();

    expect($recepcion->fresh()->hasMfaEnabled())->toBeFalse()
        ->and($recepcion->fresh()->mfa_secret)->toBeNull();
    $this->postJson('/api/v1/auth/login', ['email' => 'recepcion@alfa.test', 'password' => 'secreto-123'])->assertOk();
    expect(DB::table('security_events')->where('type', 'mfa_disabled')->value('severity'))->toBe('warning');
});

it('regenerar los códigos de recuperación invalida los anteriores', function (): void {
    $admin = mfaClinica()['admin'];
    $mfa = mfaActivar($admin);

    $nuevos = $this->actingAs($admin)->postJson('/api/v1/auth/mfa/recovery-codes', ['password' => 'secreto-123', 'code' => mfaCodigoNuevo($mfa['secret'])])
        ->assertOk()->json('data.recovery_codes');

    expect($nuevos)->toHaveCount(10)->and(array_intersect($nuevos, $mfa['codes']))->toBeEmpty();

    $this->withSession(mfaPendiente($admin))->postJson('/api/v1/auth/mfa/challenge', ['code' => $mfa['codes'][0]])->assertStatus(422);
    $this->withSession(mfaPendiente($admin))->postJson('/api/v1/auth/mfa/challenge', ['code' => $nuevos[0]])->assertOk();
});

it('con la exigencia encendida, un rol sensible sin MFA solo puede usar /auth/* hasta activarla', function (): void {
    config(['auth.mfa_enforced' => true]);
    $clinica = mfaClinica();
    $admin = $clinica['admin'];

    $this->actingAs($admin)->getJson('/api/v1/audit/logs')
        ->assertStatus(403)->assertJsonPath('code', 'mfa_enrollment_required');
    $this->actingAs($admin)->getJson('/api/v1/auth/me')
        ->assertOk()->assertJsonPath('data.mfa', ['enabled' => false, 'required' => true, 'enrollment_required' => true]);
    $this->actingAs($admin)->postJson('/api/v1/auth/mfa/setup', ['password' => 'secreto-123'])->assertOk();

    mfaActivar($admin->fresh());

    // Cada petición real arranca sin usuario en memoria; en la prueba se olvida el de la petición anterior.
    auth()->forgetGuards();
    $activado = $admin->fresh();
    $this->actingAs($activado)->getJson('/api/v1/audit/logs')->assertJsonMissingPath('code');
    $this->actingAs($activado)->getJson('/api/v1/auth/me')->assertJsonPath('data.mfa.enrollment_required', false);
});

it('la exigencia no alcanza a roles no sensibles y, apagada, a nadie', function (): void {
    $admin = mfaClinica()['admin'];
    $recepcion = mfaUsuarioConRol($admin, 'receptionist', 'recepcion@alfa.test');

    config(['auth.mfa_enforced' => true]);
    $this->actingAs($recepcion)->getJson('/api/v1/auth/me')->assertJsonPath('data.mfa', ['enabled' => false, 'required' => false, 'enrollment_required' => false]);
    $this->actingAs($recepcion)->getJson('/api/v1/audit/logs')->assertJsonMissingPath('code');

    config(['auth.mfa_enforced' => false]);
    $this->actingAs($admin)->getJson('/api/v1/audit/logs')->assertJsonMissingPath('code');
    $this->actingAs($admin)->getJson('/api/v1/auth/me')->assertJsonPath('data.mfa', ['enabled' => false, 'required' => true, 'enrollment_required' => false]);
});

it('quien tiene MFA exigida por su rol no puede desactivarla', function (): void {
    config(['auth.mfa_enforced' => true]);
    $admin = mfaClinica()['admin'];
    $mfa = mfaActivar($admin);

    $this->actingAs($admin)->postJson('/api/v1/auth/mfa/disable', ['password' => 'secreto-123', 'code' => mfaCodigoNuevo($mfa['secret'])])
        ->assertStatus(403)->assertJsonPath('code', 'mfa_required_for_role');
    expect($admin->fresh()->hasMfaEnabled())->toBeTrue();
});

it('el estado de MFA se consulta sin exponer secretos', function (): void {
    $admin = mfaClinica()['admin'];
    mfaActivar($admin);

    $respuesta = $this->actingAs($admin)->getJson('/api/v1/auth/mfa')->assertOk()
        ->assertJsonPath('data.enabled', true)->assertJsonPath('data.recovery_codes_remaining', 10);

    expect(array_keys($respuesta->json('data')))->toBe(['enabled', 'required', 'enabled_at', 'recovery_codes_remaining']);
});

it('el secreto y los códigos nunca llegan a la bitácora ni a los eventos de seguridad', function (): void {
    $admin = mfaClinica()['admin'];
    $mfa = mfaActivar($admin);

    $texto = DB::table('audit_logs')->get()->toJson().DB::table('security_events')->get()->toJson();

    expect($texto)->not->toContain($mfa['secret'])
        ->and($texto)->not->toContain('mfa_secret')->and($texto)->not->toContain('mfa_recovery_codes')
        ->and(DB::table('security_events')->where('type', 'mfa_enabled')->count())->toBe(1)
        ->and(DB::table('security_events')->where('type', 'mfa_setup_started')->count())->toBe(1);
    foreach ($mfa['codes'] as $codigo) {
        expect($texto)->not->toContain($codigo);
    }
});

it('las rutas de MFA de gestión exigen sesión', function (): void {
    $this->getJson('/api/v1/auth/mfa')->assertUnauthorized();
    $this->postJson('/api/v1/auth/mfa/setup', ['password' => 'x'])->assertUnauthorized();
    $this->postJson('/api/v1/auth/mfa/disable', ['password' => 'x', 'code' => '000000'])->assertUnauthorized();
});

it('cambiar la contraseña cierra las demás sesiones abiertas', function (): void {
    $user = User::factory()->create(['email' => 'ana@clinica.test', 'password' => 'clave-vieja-123']);

    // Sesión abierta "en otro dispositivo": se conserva su cookie para reutilizarla luego.
    $login = $this->postJson('/api/v1/auth/login', ['email' => 'ana@clinica.test', 'password' => 'clave-vieja-123'])->assertOk();
    $cookie = $login->getCookie(config('session.cookie'), decrypt: false);
    $enviar = fn () => $this->withUnencryptedCookie(config('session.cookie'), $cookie->getValue());

    // Cada petición real arranca sin usuario en memoria; en la prueba se olvida el de la petición anterior.
    auth()->forgetGuards();
    $enviar()->getJson('/api/v1/auth/me')->assertOk();

    $user->forceFill(['password' => 'clave-nueva-2026'])->save();

    auth()->forgetGuards();
    $enviar()->getJson('/api/v1/auth/me')->assertUnauthorized();
});
