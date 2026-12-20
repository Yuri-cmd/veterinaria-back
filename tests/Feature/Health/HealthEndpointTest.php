<?php

it('responde 200 con el estado de cada dependencia', function () {
    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('checks.database.status', 'ok')
        ->assertJsonPath('checks.cache.status', 'ok')
        ->assertJsonPath('checks.storage.status', 'ok');
});

it('devuelve X-Request-Id en cada respuesta', function () {
    $this->getJson('/api/v1/health')->assertHeader('X-Request-Id');
});

it('reutiliza un X-Request-Id válido enviado por el cliente', function () {
    $this->withHeaders(['X-Request-Id' => 'cliente-req-123456'])
        ->getJson('/api/v1/health')
        ->assertHeader('X-Request-Id', 'cliente-req-123456');
});

it('ignora un X-Request-Id con formato inválido y genera uno nuevo', function () {
    $response = $this->withHeaders(['X-Request-Id' => 'x'])->getJson('/api/v1/health');

    expect($response->headers->get('X-Request-Id'))->not->toBe('x');
});
