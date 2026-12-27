<?php

use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

it('el veterinario recibe identidad, titular con teléfono, alertas, alergias y condiciones crónicas', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $vet = personaConRol($clinica, 'vet@alfa.test', 'veterinarian');
    $this->actingAs($vet);
    $this->postJson("/api/v1/patients/{$paciente}/alerts", ['kind' => 'handling_risk', 'severity' => 'critical', 'title' => 'Muerde al manipular'])->assertCreated();
    $this->postJson("/api/v1/patients/{$paciente}/allergies", ['category' => 'drug', 'substance' => 'Penicilina', 'severity' => 'severe', 'reaction' => 'Texto libre que no debe salir', 'source' => 'owner'])->assertCreated();
    $this->postJson("/api/v1/patients/{$paciente}/history", ['kind' => 'chronic', 'title' => 'Dermatitis atópica', 'detail' => 'Detalle privado', 'source' => 'own_clinic'])->assertCreated();
    $this->postJson("/api/v1/patients/{$paciente}/weights", ['weight_kg' => 12.5])->assertOk();

    $respuesta = $this->getJson("/api/v1/patients/{$paciente}/emergency-summary")->assertOk()
        ->assertJsonPath('data.clinical_included', true)
        ->assertJsonPath('data.patient.id', $paciente)
        ->assertJsonPath('data.patient.is_provisional', false)
        ->assertJsonPath('data.allergies.0.substance', 'Penicilina')
        ->assertJsonPath('data.allergies.0.severity', 'severe')
        ->assertJsonPath('data.conditions.0', 'Dermatitis atópica');

    expect($respuesta->json('data.owner.full_name'))->not->toBeNull()
        ->and($respuesta->json('data.owner.phone'))->not->toBeNull()
        ->and((float) $respuesta->json('data.patient.last_weight_kg'))->toBe(12.5)
        ->and($respuesta->json('data.alerts.*.title'))->toContain('Muerde al manipular', 'Alergia: Penicilina');
    // Es un resumen: el texto libre de la reacción y del detalle no viaja.
    expect($respuesta->getContent())->not->toContain('Texto libre que no debe salir')->not->toContain('Detalle privado');
});

it('quien no ve antecedentes recibe lo operativo pero no lo clínico', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $vet = personaConRol($clinica, 'vet@alfa.test', 'veterinarian');
    $this->actingAs($vet);
    $this->postJson("/api/v1/patients/{$paciente}/allergies", ['category' => 'drug', 'substance' => 'Penicilina', 'severity' => 'severe', 'source' => 'owner'])->assertCreated();
    $this->postJson("/api/v1/patients/{$paciente}/alerts", ['kind' => 'restriction', 'severity' => 'warning', 'title' => 'No entregar sin autorización'])->assertCreated();

    $this->actingAs($clinica['recepcion']);
    $respuesta = $this->getJson("/api/v1/patients/{$paciente}/emergency-summary")->assertOk()
        ->assertJsonPath('data.clinical_included', false)
        ->assertJsonPath('data.allergies', [])
        ->assertJsonPath('data.conditions', [])
        ->assertJsonPath('data.alerts.0.title', 'No entregar sin autorización');

    expect($respuesta->json('data.alerts'))->toHaveCount(1)->and($respuesta->getContent())->not->toContain('Penicilina');
});

it('un paciente sin titular (provisional) no tiene a quién llamar', function (): void {
    [$clinica] = clinicaConPaciente($this);
    $this->actingAs($clinica['recepcion']);
    $creado = $this->postJson('/api/v1/patients/provisional', ['species' => 'dog', 'color' => 'marrón'])->assertCreated()->json('data');

    $this->getJson("/api/v1/patients/{$creado['id']}/emergency-summary")->assertOk()
        ->assertJsonPath('data.owner', null)->assertJsonPath('data.patient.is_provisional', true);
});

it('cada consulta del resumen queda en el registro de accesos y otra clínica no lo ve', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $this->actingAs($clinica['recepcion']);
    $this->getJson("/api/v1/patients/{$paciente}/emergency-summary")->assertOk();

    expect(DB::table('access_logs')->where('resource_type', 'patient_emergency_summary')->where('resource_id', $paciente)->count())->toBe(1);

    [$otra] = clinicaConPaciente($this, '20987654321', 'BETA');
    $this->actingAs($otra['recepcion']);
    $this->getJson("/api/v1/patients/{$paciente}/emergency-summary")->assertNotFound();
});
