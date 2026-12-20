<?php

use App\Models\User;
use App\Modules\Auth\Infrastructure\Notifications\ResetPasswordNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

function claveNuevaPrueba(array $extra = []): array
{
    return ['password' => 'clave-nueva-2026', 'password_confirmation' => 'clave-nueva-2026', ...$extra];
}

it('envía el enlace de recuperación a una cuenta activa, con la dirección del frontend', function (): void {
    Notification::fake();
    $user = User::factory()->create(['email' => 'ana@clinica.test']);

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'ANA@clinica.test'])->assertStatus(202);

    Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $n) use ($user): bool {
        $url = $n->toMail($user)->actionUrl;

        expect($url)->toStartWith(config('app.frontend_url').'/restablecer-contrasena?token=')
            ->and($url)->toContain('email='.urlencode('ana@clinica.test'));

        return true;
    });
});

it('responde igual con cuenta inexistente, suspendida o activa y solo envía a la activa (sin enumeración)', function (): void {
    Notification::fake();
    User::factory()->create(['email' => 'ana@clinica.test']);
    User::factory()->create(['email' => 'baja@clinica.test', 'status' => User::STATUS_SUSPENDED]);

    $activa = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'ana@clinica.test']);
    $inexistente = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nadie@clinica.test']);
    $suspendida = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'baja@clinica.test']);

    foreach ([$inexistente, $suspendida] as $respuesta) {
        expect($respuesta->status())->toBe($activa->status())
            ->and($respuesta->json())->toBe($activa->json());
    }

    Notification::assertSentTimes(ResetPasswordNotification::class, 1);
});

it('registra la solicitud como evento de seguridad sin guardar el correo en claro', function (): void {
    Notification::fake();
    User::factory()->create(['email' => 'ana@clinica.test']);

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'ana@clinica.test'])->assertStatus(202);

    $metadata = (string) DB::table('security_events')->where('type', 'password_reset_requested')->value('metadata');
    expect($metadata)->toContain('email_hash')->and($metadata)->not->toContain('ana@clinica.test');
});

it('limita las solicitudes de enlace por minuto', function (): void {
    Notification::fake();

    foreach (range(1, 5) as $i) {
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'ana@clinica.test'])->assertStatus(202);
    }

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'ana@clinica.test'])->assertStatus(429);
});

it('restablece la contraseña con el token y este solo sirve una vez', function (): void {
    $user = User::factory()->create(['email' => 'ana@clinica.test', 'password' => 'clave-vieja-123']);
    $token = Password::broker()->createToken($user);

    $this->postJson('/api/v1/auth/reset-password', ['token' => $token, 'email' => 'ana@clinica.test', ...claveNuevaPrueba()])
        ->assertOk();

    expect(Hash::check('clave-nueva-2026', $user->fresh()->password))->toBeTrue()
        ->and(Hash::check('clave-vieja-123', $user->fresh()->password))->toBeFalse();

    $this->postJson('/api/v1/auth/reset-password', ['token' => $token, 'email' => 'ana@clinica.test', ...claveNuevaPrueba()])
        ->assertStatus(422)
        ->assertJsonPath('errors.token.0', 'El enlace no es válido o venció. Solicita uno nuevo.');

    expect(DB::table('security_events')->where('type', 'password_reset_completed')->count())->toBe(1);
});

it('tras restablecer se puede iniciar sesión con la clave nueva y no con la vieja', function (): void {
    $user = User::factory()->create(['email' => 'ana@clinica.test', 'password' => 'clave-vieja-123']);
    $token = Password::broker()->createToken($user);
    $this->postJson('/api/v1/auth/reset-password', ['token' => $token, 'email' => 'ana@clinica.test', ...claveNuevaPrueba()])->assertOk();

    $this->postJson('/api/v1/auth/login', ['email' => 'ana@clinica.test', 'password' => 'clave-vieja-123'])->assertStatus(422);
    $this->postJson('/api/v1/auth/login', ['email' => 'ana@clinica.test', 'password' => 'clave-nueva-2026'])->assertOk();
});

it('un enlace inválido, de otra cuenta, de una cuenta suspendida o inexistente falla igual', function (): void {
    $ana = User::factory()->create(['email' => 'ana@clinica.test']);
    $baja = User::factory()->create(['email' => 'baja@clinica.test', 'status' => User::STATUS_SUSPENDED]);
    $tokenDeAna = Password::broker()->createToken($ana);
    $tokenDeBaja = Password::broker()->createToken($baja);

    $casos = [
        ['token' => 'inventado', 'email' => 'ana@clinica.test'],
        ['token' => $tokenDeAna, 'email' => 'baja@clinica.test'],
        ['token' => $tokenDeBaja, 'email' => 'baja@clinica.test'],
        ['token' => $tokenDeAna, 'email' => 'nadie@clinica.test'],
    ];

    foreach ($casos as $caso) {
        $this->postJson('/api/v1/auth/reset-password', [...$caso, ...claveNuevaPrueba()])
            ->assertStatus(422)
            ->assertJsonPath('errors.token.0', 'El enlace no es válido o venció. Solicita uno nuevo.');
    }

    expect(Hash::check('clave-nueva-2026', $baja->fresh()->password))->toBeFalse();
});

it('el enlace vence a los 60 minutos', function (): void {
    $user = User::factory()->create(['email' => 'ana@clinica.test']);
    $token = Password::broker()->createToken($user);

    $this->travel(61)->minutes();

    $this->postJson('/api/v1/auth/reset-password', ['token' => $token, 'email' => 'ana@clinica.test', ...claveNuevaPrueba()])->assertStatus(422);
});

it('exige una contraseña robusta y confirmada, con mensajes en español', function (): void {
    $user = User::factory()->create(['email' => 'ana@clinica.test']);
    $token = Password::broker()->createToken($user);
    $base = ['token' => $token, 'email' => 'ana@clinica.test'];

    $this->postJson('/api/v1/auth/reset-password', [...$base, 'password' => 'corta1', 'password_confirmation' => 'corta1'])
        ->assertStatus(422)->assertJsonValidationErrors('password');
    $this->postJson('/api/v1/auth/reset-password', [...$base, 'password' => 'sololetrasabcdef', 'password_confirmation' => 'sololetrasabcdef'])
        ->assertStatus(422)->assertJsonPath('errors.password.0', 'la contraseña debe incluir al menos un número.');
    $this->postJson('/api/v1/auth/reset-password', [...$base, 'password' => 'clave-nueva-2026', 'password_confirmation' => 'otra-distinta-1'])
        ->assertStatus(422)->assertJsonPath('errors.password.0', 'La confirmación de la contraseña no coincide.');

    // Ninguno de los intentos fallidos gastó el token.
    $this->postJson('/api/v1/auth/reset-password', [...$base, ...claveNuevaPrueba()])->assertOk();
});

it('el cuerpo del correo está en español', function (): void {
    $user = User::factory()->create(['email' => 'ana@clinica.test', 'name' => 'Ana']);

    $html = (string) (new ResetPasswordNotification('t0k3n'))->toMail($user)->render();

    expect($html)->toContain('Restablecer contraseña')
        ->and($html)->toContain('Hola, Ana')
        ->and($html)->toContain('Todos los derechos reservados.')
        ->and($html)->not->toContain('Regards');
});

it('los límites de cada ruta son independientes: iniciar sesión varias veces no bloquea la recuperación', function (): void {
    Notification::fake();
    User::factory()->create(['email' => 'ana@clinica.test', 'password' => 'clave-vieja-123']);

    foreach (range(1, 6) as $i) {
        $this->postJson('/api/v1/auth/login', ['email' => 'ana@clinica.test', 'password' => 'clave-vieja-123'])->assertOk();
    }

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'ana@clinica.test'])->assertStatus(202);
});

it('limita por correo las solicitudes de enlace aunque cambie la IP', function (): void {
    Notification::fake();

    foreach (range(1, 10) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])->postJson('/api/v1/auth/forgot-password', ['email' => 'victima@clinica.test'])->assertStatus(202);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])->postJson('/api/v1/auth/forgot-password', ['email' => 'victima@clinica.test'])->assertStatus(429);
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])->postJson('/api/v1/auth/forgot-password', ['email' => 'otra@clinica.test'])->assertStatus(202);
});
