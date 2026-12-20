<?php

it('responde 404 en formato RFC 9457 para rutas de API inexistentes', function () {
    $this->getJson('/api/v1/no-existe')
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('type', 'about:blank')
        ->assertJsonPath('status', 404)
        ->assertJsonPath('title', 'No encontrado')
        ->assertJsonStructure(['type', 'title', 'status', 'detail', 'instance', 'request_id']);
});

it('incluye el request_id del cliente en los errores de la API', function () {
    $this->withHeaders(['X-Request-Id' => 'cliente-req-987654'])
        ->getJson('/api/v1/no-existe')
        ->assertJsonPath('request_id', 'cliente-req-987654');
});
