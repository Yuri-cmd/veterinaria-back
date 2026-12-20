<?php

use App\Models\User;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Cookie;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
    User::factory()->create(['email' => 'ana@clinica.test', 'password' => 'secreto-123']);
});

/**
 * @return Cookie|null
 */
function cookieDeRecordar(TestResponse $respuesta)
{
    return collect($respuesta->baseResponse->headers->getCookies())
        ->first(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_web_'));
}

it('sin marcar "mantener sesión" no se crea la cookie de recordarme', function (): void {
    $respuesta = $this->postJson('/api/v1/auth/login', ['email' => 'ana@clinica.test', 'password' => 'secreto-123']);

    $respuesta->assertOk();
    expect(cookieDeRecordar($respuesta))->toBeNull();
});

it('al marcar "mantener sesión" se crea una cookie que dura 14 días, no 400', function (): void {
    $respuesta = $this->postJson('/api/v1/auth/login', [
        'email' => 'ana@clinica.test',
        'password' => 'secreto-123',
        'remember' => true,
    ]);

    $respuesta->assertOk();
    $cookie = cookieDeRecordar($respuesta);

    expect($cookie)->not->toBeNull();
    $dias = ($cookie->getExpiresTime() - now()->getTimestamp()) / 86400;
    expect($dias)->toBeGreaterThan(13.9)->toBeLessThan(14.1);
});

it('rechaza un valor de recordar que no sea booleano', function (): void {
    $this->postJson('/api/v1/auth/login', [
        'email' => 'ana@clinica.test',
        'password' => 'secreto-123',
        'remember' => 'quizas',
    ])->assertStatus(422)->assertJsonValidationErrors(['remember']);
});
