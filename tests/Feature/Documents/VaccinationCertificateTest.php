<?php

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

/** @return array{0: array<string, mixed>, 1: string, 2: string} clínica, paciente y producto; queda autenticado el veterinario */
function clinicaParaCertificar(mixed $test): array
{
    [$clinica, $paciente, $vet] = clinicaDeConsulta($test);
    conCredencial($clinica, $vet);
    $test->actingAs(personaConRol($clinica, 'director@alfa.test', 'medical_director'));
    $producto = (string) $test->postJson('/api/v1/preventive/products', ['name' => 'Antirrábica', 'kind' => 'vaccine', 'species' => ['dog']])->assertCreated()->json('data.id');
    $test->actingAs($vet);

    return [$clinica, $paciente, $producto];
}

function aplicar(mixed $test, string $paciente, string $producto, int $dias, array $extra = []): string
{
    return (string) $test->postJson('/api/v1/preventive/applications', [
        'patient_id' => $paciente, 'product_id' => $producto, 'applied_on' => now('America/Lima')->addDays($dias)->toDateString(), ...$extra,
    ])->assertCreated()->json('data.id');
}

it('certifica solo las vacunas aplicadas en la clínica, con número y PDF, y no se edita a mano', function (): void {
    [, $paciente, $producto] = clinicaParaCertificar($this);
    $pedido = ['patient_id' => $paciente, 'template_id' => plantilla('Certificado de vacunación')];

    aplicar($this, $paciente, $producto, -400, ['is_external' => true, 'lot' => 'DECLARADA']);
    $this->postJson('/api/v1/documents/records', $pedido)->assertStatus(422)->assertJsonPath('code', 'no_vaccines');

    aplicar($this, $paciente, $producto, -3, ['lot' => 'L-77']);
    $borrador = $this->postJson('/api/v1/documents/records', $pedido)->assertCreated()->json('data');
    expect($borrador['body'])->toContain('Antirrábica · lote L-77')->not->toContain('DECLARADA')->not->toContain('{{');

    $this->patchJson("/api/v1/documents/records/{$borrador['id']}", ['body' => 'Otra vacuna', 'lock_version' => $borrador['lock_version']])
        ->assertStatus(409)->assertJsonPath('code', 'generated_document');
    $emitido = $this->postJson("/api/v1/documents/records/{$borrador['id']}/issue", ['lock_version' => $borrador['lock_version']])->assertOk()->json('data');
    expect($emitido['code'])->toStartWith('DOC-');
    $this->get("/api/v1/documents/records/{$emitido['id']}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
});

it('no emite un borrador si el carné cambió después de prepararlo', function (): void {
    [, $paciente, $producto] = clinicaParaCertificar($this);
    $aplicacion = aplicar($this, $paciente, $producto, -3);
    $borrador = $this->postJson('/api/v1/documents/records', ['patient_id' => $paciente, 'template_id' => plantilla('Certificado de vacunación')])->assertCreated()->json('data');

    $this->postJson("/api/v1/preventive/applications/{$aplicacion}/void", ['reason' => 'Se anotó en otro paciente'])->assertOk();
    $this->postJson("/api/v1/documents/records/{$borrador['id']}/issue", ['lock_version' => $borrador['lock_version']])
        ->assertStatus(409)->assertJsonPath('code', 'record_changed');
});

it('la plantilla del certificado no puede perder el lugar de las vacunas', function (): void {
    [$clinica] = clinicaParaCertificar($this);
    $this->actingAs(personaConRol($clinica, 'plantillas@alfa.test', 'medical_director'));

    $this->patchJson('/api/v1/documents/templates/'.plantilla('Certificado de vacunación'), ['body' => 'Texto libre'])->assertStatus(422)->assertJsonValidationErrors('body');
});
