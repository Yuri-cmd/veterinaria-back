<?php

use App\Models\User;
use Illuminate\Testing\TestResponse;

const LOGIN_URL = '/api/v1/auth/login';
const PASSWORD = 'secreto-123';

beforeEach(function (): void {
    // Las peticiones del SPA se reconocen por el Origin; así se activa la sesión con cookie.
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

function intentar(mixed $test, string $email, string $password): TestResponse
{
    return $test->postJson(LOGIN_URL, ['email' => $email, 'password' => $password]);
}

it('inicia sesión con credenciales correctas y devuelve al usuario sin datos sensibles', function (): void {
    $user = User::factory()->create(['email' => 'ana@clinica.test', 'password' => PASSWORD]);

    intentar($this, 'ana@clinica.test', PASSWORD)
        ->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.email', 'ana@clinica.test')
        ->assertJsonMissingPath('data.password');

    $this->assertAuthenticatedAs($user, 'web');
});

it('ignora mayúsculas y espacios en el correo', function (): void {
    User::factory()->create(['email' => 'ana@clinica.test', 'password' => PASSWORD]);

    intentar($this, '  ANA@Clinica.test ', PASSWORD)->assertOk();
});

it('valida la forma de los datos antes de revisar credenciales', function (): void {
    $this->postJson(LOGIN_URL, ['email' => 'no-es-correo'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['email', 'password']);
});

it('responde igual con contraseña errónea, correo inexistente y usuario suspendido (sin enumeración)', function (): void {
    User::factory()->create(['email' => 'ana@clinica.test', 'password' => PASSWORD]);
    User::factory()->create(['email' => 'baja@clinica.test', 'password' => PASSWORD, 'status' => User::STATUS_SUSPENDED]);

    $passwordMala = intentar($this, 'ana@clinica.test', 'incorrecta');
    $inexistente = intentar($this, 'nadie@clinica.test', PASSWORD);
    $suspendido = intentar($this, 'baja@clinica.test', PASSWORD);

    foreach ([$passwordMala, $inexistente, $suspendido] as $respuesta) {
        $respuesta->assertStatus(422)->assertJsonPath('errors.email.0', 'Las credenciales no son correctas.');
    }

    expect($inexistente->json('errors'))->toBe($passwordMala->json('errors'))
        ->and($suspendido->json('errors'))->toBe($passwordMala->json('errors'));
    $this->assertGuest('web');
});

it('bloquea 1 minuto tras 5 fallos, incluso si luego se envía la contraseña correcta', function (): void {
    // El segundo no debe cambiar a mitad de la prueba: Retry-After se mide en segundos enteros.
    $this->freezeSecond();
    User::factory()->create(['email' => 'ana@clinica.test', 'password' => PASSWORD]);

    foreach (range(1, 5) as $_) {
        intentar($this, 'ana@clinica.test', 'incorrecta')->assertStatus(422);
    }

    intentar($this, 'ana@clinica.test', PASSWORD)
        ->assertStatus(429)
        ->assertHeader('Retry-After', '60')
        ->assertHeader('Content-Type', 'application/problem+json');
    $this->assertGuest('web');
});

it('el bloqueo se alarga con cada fallo adicional (progresivo)', function (): void {
    User::factory()->create(['email' => 'ana@clinica.test', 'password' => PASSWORD]);

    foreach (range(1, 5) as $_) {
        intentar($this, 'ana@clinica.test', 'incorrecta');
    }
    $this->travel(61)->seconds();

    intentar($this, 'ana@clinica.test', 'incorrecta')->assertStatus(422);
    intentar($this, 'ana@clinica.test', PASSWORD)->assertStatus(429)->assertHeader('Retry-After', '300');
});

it('un correo inexistente se bloquea igual que uno real', function (): void {
    foreach (range(1, 5) as $_) {
        intentar($this, 'fantasma@clinica.test', 'incorrecta')->assertStatus(422);
    }

    intentar($this, 'fantasma@clinica.test', 'incorrecta')->assertStatus(429);
});

it('un acceso correcto reinicia el contador de fallos', function (): void {
    User::factory()->create(['email' => 'ana@clinica.test', 'password' => PASSWORD]);

    foreach (range(1, 4) as $_) {
        intentar($this, 'ana@clinica.test', 'incorrecta');
    }
    intentar($this, 'ana@clinica.test', PASSWORD)->assertOk();

    foreach (range(1, 4) as $_) {
        intentar($this, 'ana@clinica.test', 'incorrecta')->assertStatus(422);
    }
});

it('me devuelve 401 en formato problem+json sin sesión', function (): void {
    $this->getJson('/api/v1/auth/me')
        ->assertUnauthorized()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('title', 'No autenticado');
});

it('me devuelve al usuario con sesión activa', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user, 'web')->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id);
});

it('cierra la sesión', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user, 'web')->postJson('/api/v1/auth/logout')->assertNoContent();

    $this->assertGuest('web');
});
