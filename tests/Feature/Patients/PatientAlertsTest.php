<?php

use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

/** @return array<string, mixed> */
function alertaValida(array $override = []): array
{
    return ['kind' => 'handling_risk', 'severity' => 'critical', 'title' => 'Muerde al manipular', 'detail' => 'Usar bozal.', ...$override];
}

it('recepción registra un riesgo de manejo y todo quien ve al paciente lo ve', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $this->actingAs($clinica['recepcion']);

    $this->postJson("/api/v1/patients/{$paciente}/alerts", alertaValida())->assertCreated()
        ->assertJsonPath('data.status', 'active')->assertJsonPath('data.created_by.name', 'Receptionist');

    // El técnico no gestiona alertas, pero sí las ve al atender al paciente.
    $this->actingAs($clinica['tecnico']);
    $this->getJson("/api/v1/patients/{$paciente}/alerts")->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Muerde al manipular')->assertJsonPath('data.0.origin', 'manual')->assertJsonPath('data.0.severity', 'critical');
    $this->postJson("/api/v1/patients/{$paciente}/alerts", alertaValida())->assertForbidden();
});

it('las alertas clínicas (alergia, enfermedad crónica) solo las ve quien puede ver antecedentes', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $vet = personaConRol($clinica, 'vet@alfa.test', 'veterinarian');
    $this->actingAs($vet);
    $this->postJson("/api/v1/patients/{$paciente}/alerts", alertaValida(['severity' => 'warning', 'kind' => 'restriction', 'title' => 'No entregar sin autorización']))->assertCreated();
    $this->postJson("/api/v1/patients/{$paciente}/allergies", ['category' => 'drug', 'substance' => 'Penicilina', 'severity' => 'life_threatening', 'source' => 'owner'])->assertCreated();
    $this->postJson("/api/v1/patients/{$paciente}/allergies", ['category' => 'food', 'substance' => 'Pollo', 'severity' => 'mild', 'source' => 'owner'])->assertCreated();
    $this->postJson("/api/v1/patients/{$paciente}/history", ['kind' => 'chronic', 'title' => 'Dermatitis atópica', 'source' => 'own_clinic'])->assertCreated();
    $this->postJson("/api/v1/patients/{$paciente}/history", ['kind' => 'surgical', 'title' => 'Cirugía de cadera', 'source' => 'owner'])->assertCreated();

    // El veterinario ve todo, de lo más importante a lo menos.
    $titulos = $this->getJson("/api/v1/patients/{$paciente}/alerts")->assertOk()->json('data.*.title');
    expect($titulos)->toBe(['Alergia: Penicilina', 'No entregar sin autorización', 'Alergia: Pollo', 'Condición crónica: Dermatitis atópica']);

    // Recepción solo ve lo operativo; lo clínico no le llega.
    $this->actingAs($clinica['recepcion']);
    $this->getJson("/api/v1/patients/{$paciente}/alerts")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'No entregar sin autorización');
});

it('lo resuelto o marcado como error deja de ser alerta, pero no se borra', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $this->actingAs($clinica['recepcion']);
    $alerta = $this->postJson("/api/v1/patients/{$paciente}/alerts", alertaValida())->assertCreated()->json('data');
    $ruta = "/api/v1/patients/{$paciente}/alerts/{$alerta['id']}";
    $base = alertaValida();

    $resuelta = $this->putJson($ruta, [...$base, 'status' => 'resolved', 'lock_version' => $alerta['lock_version']])->assertOk()->assertJsonPath('data.status', 'resolved')->json('data');
    $this->getJson("/api/v1/patients/{$paciente}/alerts")->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/patients/{$paciente}/alerts/manage")->assertOk()->assertJsonCount(1, 'data');

    $reactivada = $this->putJson($ruta, [...$base, 'status' => 'active', 'lock_version' => $resuelta['lock_version']])->assertOk()->json('data');
    $this->putJson($ruta, [...$base, 'status' => 'entered_in_error', 'lock_version' => $reactivada['lock_version']])->assertStatus(422)->assertJsonValidationErrors('status_reason');
    $this->putJson($ruta, [...$base, 'status' => 'entered_in_error', 'status_reason' => 'Era de otro paciente', 'lock_version' => $reactivada['lock_version']])->assertOk()
        ->assertJsonPath('data.status', 'entered_in_error')->assertJsonPath('data.status_reason', 'Era de otro paciente');
    $this->getJson("/api/v1/patients/{$paciente}/alerts")->assertJsonCount(0, 'data');
    expect(DB::table('patient_alerts')->count())->toBe(1);
});

it('valida el tipo, la importancia y el título', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $this->actingAs($clinica['recepcion']);

    $this->postJson("/api/v1/patients/{$paciente}/alerts", alertaValida(['kind' => 'otra']))->assertStatus(422)->assertJsonValidationErrors('kind');
    $this->postJson("/api/v1/patients/{$paciente}/alerts", alertaValida(['severity' => 'grave']))->assertStatus(422)->assertJsonValidationErrors('severity');
    $this->postJson("/api/v1/patients/{$paciente}/alerts", alertaValida(['title' => 'ab']))->assertStatus(422)->assertJsonValidationErrors('title');
});

it('dos personas editando la misma alerta: la segunda recibe el conflicto', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $this->actingAs($clinica['recepcion']);
    $alerta = $this->postJson("/api/v1/patients/{$paciente}/alerts", alertaValida())->assertCreated()->json('data');
    $ruta = "/api/v1/patients/{$paciente}/alerts/{$alerta['id']}";

    $this->putJson($ruta, [...alertaValida(['title' => 'Muerde mucho']), 'lock_version' => $alerta['lock_version']])->assertOk();
    $this->putJson($ruta, [...alertaValida(['title' => 'Otro texto']), 'lock_version' => $alerta['lock_version']])->assertStatus(409)->assertJsonPath('code', 'stale_record');
});

it('un paciente fallecido no recibe alertas nuevas', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $this->actingAs($clinica['recepcion']);
    $version = $this->getJson("/api/v1/patients/{$paciente}")->assertOk()->json('data.lock_version');
    $this->actingAs(personaConRol($clinica, 'vet@alfa.test', 'veterinarian'));
    $this->postJson("/api/v1/patients/{$paciente}/death", ['lock_version' => $version, 'deceased_at' => '2026-12-20T15:30', 'death_type' => 'natural'])->assertOk();

    $this->postJson("/api/v1/patients/{$paciente}/alerts", alertaValida())->assertStatus(409)->assertJsonPath('code', 'patient_deceased');
});

it('el listado marca a cada paciente con su alerta más importante según lo que quien consulta puede ver', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $this->actingAs($clinica['recepcion']);
    $segundo = $this->postJson('/api/v1/patients', ['name' => 'Luna', 'species' => 'cat', 'owners' => [['client_id' => DB::table('clients')->value('id')]]])->assertCreated()->json('data.id');
    $this->postJson("/api/v1/patients/{$paciente}/alerts", alertaValida(['severity' => 'warning', 'kind' => 'restriction', 'title' => 'Solo con bozal']))->assertCreated();

    $vet = personaConRol($clinica, 'vet@alfa.test', 'veterinarian');
    $this->actingAs($vet);
    $this->postJson("/api/v1/patients/{$segundo}/allergies", ['category' => 'drug', 'substance' => 'Penicilina', 'severity' => 'severe', 'source' => 'owner'])->assertCreated();
    $niveles = fn () => collect($this->getJson('/api/v1/patients?status=all')->assertOk()->json('data'))->pluck('alert_level', 'name')->all();

    expect($niveles())->toBe(['Luna' => 'critical', 'Max' => 'warning']);

    // Recepción no ve la alergia: Luna no tiene alerta operativa.
    $this->actingAs($clinica['recepcion']);
    expect($niveles())->toBe(['Luna' => null, 'Max' => 'warning']);
});

it('las alertas de otra clínica responden como si no existieran', function (): void {
    [$alfa, $pacienteAlfa] = clinicaConPaciente($this);
    [$zeta, $pacienteZeta] = clinicaConPaciente($this, '20987654321', 'zeta');
    $this->actingAs($zeta['recepcion']);
    $ajena = $this->postJson("/api/v1/patients/{$pacienteZeta}/alerts", alertaValida(['title' => 'Alerta Zeta']))->assertCreated()->json('data');

    $this->actingAs($alfa['recepcion']);
    $this->getJson("/api/v1/patients/{$pacienteZeta}/alerts")->assertNotFound();
    $this->getJson("/api/v1/patients/{$pacienteZeta}/alerts/manage")->assertNotFound();
    $this->postJson("/api/v1/patients/{$pacienteZeta}/alerts", alertaValida())->assertNotFound();
    $this->putJson("/api/v1/patients/{$pacienteAlfa}/alerts/{$ajena['id']}", [...alertaValida(), 'lock_version' => 0])->assertNotFound();
    expect(DB::table('patient_alerts')->where('id', $ajena['id'])->value('title'))->toBe('Alerta Zeta');
});
