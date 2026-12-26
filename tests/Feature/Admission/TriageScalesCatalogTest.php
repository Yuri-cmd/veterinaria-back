<?php

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

/** @return list<string> */
function valoresDe(array $opciones): array
{
    return array_column($opciones, 'value');
}

it('cada clínica renombra o desactiva opciones del triaje sin tocar el código ni a otras clínicas', function (): void {
    [$clinica, $paciente, $agenda, $vet] = clinicaDeAdmision($this);
    $admin = personaConRol($clinica, 'admin2@alfa.test', 'clinic_admin');
    $cita = citaDeHoy($clinica, $paciente, $agenda);

    $this->actingAs($clinica['recepcion']);
    $id = $this->postJson('/api/v1/admission/admissions', ['appointment_id' => $cita->id])->assertCreated()->json('data.id');

    $this->actingAs($vet);
    $escalas = $this->getJson('/api/v1/admission/scales')->assertOk()->json('data');
    expect(valoresDe($escalas['scales']['hydration']))->toBe(['normal', 'mild', 'moderate', 'severe'])
        ->and($escalas['labels']['hydration']['mild'])->toBe('Deshidratación leve')
        ->and(valoresDe($escalas['flags']))->toContain('poisoning');

    $this->actingAs($admin);
    $this->putJson('/api/v1/catalogs/triage_hydration/mild', ['name' => 'Deshidratación ligera'])->assertOk();
    $this->postJson('/api/v1/catalogs/triage_hydration/severe/deactivate')->assertOk();
    $this->postJson('/api/v1/catalogs/triage_flag/poisoning/deactivate')->assertOk();
    // Solo se renombra o se desactiva: no se inventan opciones nuevas.
    $this->postJson('/api/v1/catalogs/triage_hydration', ['code' => 'nueva', 'name' => 'Nueva'])->assertStatus(409);

    $this->actingAs($vet);
    $escalas = $this->getJson('/api/v1/admission/scales')->assertOk()->json('data');
    expect(valoresDe($escalas['scales']['hydration']))->toBe(['normal', 'mild', 'moderate'])
        ->and(collect($escalas['scales']['hydration'])->firstWhere('value', 'mild')['label'])->toBe('Deshidratación ligera')
        // El nombre de una opción desactivada se conserva para mostrar triajes antiguos.
        ->and($escalas['labels']['hydration']['severe'])->toBe('Deshidratación grave')
        ->and(valoresDe($escalas['flags']))->not->toContain('poisoning');

    $this->postJson("/api/v1/admission/admissions/{$id}/triage", ['hydration' => 'severe'])->assertUnprocessable()->assertJsonValidationErrors('hydration');
    $this->postJson("/api/v1/admission/admissions/{$id}/triage", ['flags' => ['poisoning']])->assertUnprocessable()->assertJsonValidationErrors('flags.0');
    $this->postJson("/api/v1/admission/admissions/{$id}/triage", ['hydration' => 'mild', 'flags' => ['seizures']])->assertOk();

    // Otra clínica sigue con las escalas del sistema.
    $ajena = clinicaDeClientes('20987654326', 'zeta');
    $this->actingAs(personaConRol($ajena, 'vet@zeta.test', 'veterinarian'));
    $ajenas = $this->getJson('/api/v1/admission/scales')->assertOk()->json('data');
    expect(valoresDe($ajenas['scales']['hydration']))->toBe(['normal', 'mild', 'moderate', 'severe'])
        ->and(collect($ajenas['scales']['hydration'])->firstWhere('value', 'mild')['label'])->toBe('Deshidratación leve');
});
