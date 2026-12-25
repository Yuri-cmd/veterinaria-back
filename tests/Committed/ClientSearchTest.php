<?php

// La búsqueda de texto usa FULLTEXT de InnoDB, que solo ve filas confirmadas: estas pruebas confirman sus datos
// (ver tests/Support/CommittedTestCase.php) en vez de quedar dentro de la transacción que envuelve a las de Feature.

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

it('busca "jose perez" y encuentra a José Pérez; también por documento, teléfono y correo', function (): void {
    $clinica = clinicaDeClientes();
    $this->actingAs($clinica['recepcion']);
    $jose = $this->postJson('/api/v1/clients', clienteValido())->assertCreated()->json('data.id');
    $this->postJson('/api/v1/clients', clienteValido(['full_name' => 'Marta Ríos Soto', 'document_number' => '70001234', 'contacts' => [['type' => 'phone', 'value' => '912 345 678']], 'addresses' => []]))->assertCreated();

    $busca = fn (string $q): array => collect($this->getJson('/api/v1/clients?q='.urlencode($q))->assertOk()->json('data'))->pluck('full_name')->all();

    expect($busca('jose perez'))->toBe(['José Pérez Quispe'])
        ->and($busca('JOSÉ PÉREZ'))->toBe(['José Pérez Quispe'])
        ->and($busca('perez jose'))->toBe(['José Pérez Quispe'])
        ->and($busca('quispe'))->toBe(['José Pérez Quispe'])
        ->and($busca('45678912'))->toBe(['José Pérez Quispe'])
        ->and($busca('456789'))->toBe(['José Pérez Quispe'])
        ->and($busca('987 654 321'))->toBe(['José Pérez Quispe'])
        ->and($busca('+51 987654321'))->toBe(['José Pérez Quispe'])
        ->and($busca('jose.perez@correo.test'))->toBe(['José Pérez Quispe'])
        ->and($busca('rios'))->toBe(['Marta Ríos Soto'])
        ->and($busca('912345678'))->toBe(['Marta Ríos Soto'])
        ->and($busca('zzzz'))->toBe([])
        ->and($busca('a'))->toBe([]);

    $fila = $this->getJson('/api/v1/clients?q=jose')->json('data.0');
    expect($fila)->toMatchArray(['id' => $jose, 'primary_phone' => '987 654 321', 'primary_email' => 'Jose.Perez@Correo.test'])->and($fila)->not->toHaveKey('contacts');
});

it('la búsqueda no cruza clínicas', function (): void {
    $alfa = clinicaDeClientes();
    $beta = clinicaDeClientes('20987654321', 'beta');
    $this->actingAs($alfa['recepcion']);
    $this->postJson('/api/v1/clients', clienteValido())->assertCreated();

    $this->actingAs($beta['recepcion']);
    expect($this->getJson('/api/v1/clients?q=jose')->json('data'))->toBe([]);
    expect($this->getJson('/api/v1/clients?q=45678912')->json('data'))->toBe([]);

    $this->actingAs($alfa['recepcion']);
    expect($this->getJson('/api/v1/clients?q=jose')->json('data'))->toHaveCount(1);
});
