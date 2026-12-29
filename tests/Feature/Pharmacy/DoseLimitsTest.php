<?php

use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

/** La dirección médica fija el máximo; devuelve el veterinario, con peso de 10 kg, listo para recetar. */
function conLimite(mixed $test, array $limite): array
{
    [$clinica, $paciente, $vet] = clinicaDeConsulta($test);
    conCredencial($clinica, $vet);
    conPeso($clinica, $paciente, 10);
    $medicamento = medicamentoDe('Amoxicilina');
    $especie = (string) DB::table('patients')->where('id', $paciente)->value('species');
    $test->actingAs(personaConRol($clinica, 'director@alfa.test', 'medical_director'));
    $test->putJson("/api/v1/pharmacy/medications/{$medicamento}/dose-limits", ['limits' => [['species' => $especie, ...$limite]]])->assertOk();
    $test->actingAs($vet);

    return [$paciente, $medicamento, $especie, $clinica];
}

function avisos(mixed $test, string $paciente, array $linea): array
{
    return collect($test->postJson('/api/v1/pharmacy/prescriptions', ['patient_id' => $paciente, 'items' => [lineaDeAmoxicilina($linea)]])->assertCreated()->json('data.warnings'))->pluck('code')->all();
}

it('avisa cuando la toma o el día pasan el máximo de la especie, convirtiendo unidades', function (): void {
    [$paciente] = conLimite($this, ['unit' => 'mg_kg', 'max_per_dose' => 25, 'max_per_day' => 50]);

    expect(avisos($this, $paciente, ['dose_amount' => 20]))->not->toContain('dose_above_limit', 'daily_dose_above_limit')
        ->and(avisos($this, $paciente, ['dose_amount' => 30]))->toContain('dose_above_limit', 'daily_dose_above_limit')
        ->and(avisos($this, $paciente, ['dose_amount' => 20, 'frequency_hours' => 8]))->toContain('daily_dose_above_limit')->not->toContain('dose_above_limit')
        // 0.4 g para 10 kg son 40 mg por kilo.
        ->and(avisos($this, $paciente, ['dose_amount' => 0.4, 'dose_unit' => 'g']))->toContain('dose_above_limit')
        ->and(avisos($this, $paciente, ['dose_amount' => 1, 'dose_unit' => 'tablet']))->toContain('dose_limit_unchecked');
    $lista = $this->getJson("/api/v1/pharmacy/prescriptions?patient_id={$paciente}")->json('data');
    expect(collect($lista)->pluck('warnings')->flatten(1)->pluck('code')->all())->toContain('dose_above_limit');
});

it('solo la dirección médica fija máximos, sin especies repetidas ni día menor que la toma', function (): void {
    [, $medicamento, $especie, $clinica] = conLimite($this, ['unit' => 'mg_kg', 'max_per_dose' => 25]);
    $url = "/api/v1/pharmacy/medications/{$medicamento}/dose-limits";
    $uno = ['species' => $especie, 'unit' => 'mg_kg', 'max_per_dose' => 25];

    $this->putJson($url, ['limits' => []])->assertForbidden();
    $this->actingAs(personaConRol($clinica, 'otro@alfa.test', 'medical_director'));
    $this->putJson($url, ['limits' => [$uno, $uno]])->assertStatus(422);
    $this->putJson($url, ['limits' => [[...$uno, 'max_per_day' => 10]]])->assertStatus(422);
    $this->putJson($url, ['limits' => [[...$uno, 'species' => 'dragon']]])->assertStatus(422);
    $this->putJson($url, ['limits' => []])->assertOk()->assertJsonPath('data.dose_limits', []);
});

it('entrega a la calculadora el último peso y los máximos de la especie', function (): void {
    [$paciente, $medicamento] = conLimite($this, ['unit' => 'mg_kg', 'max_per_dose' => 25]);

    $this->getJson("/api/v1/pharmacy/dose-context?patient_id={$paciente}")->assertOk()
        ->assertJsonPath('data.weight_kg', 10)
        ->assertJsonPath('data.weight_stale', false)
        ->assertJsonPath('data.limits.0.medication_id', $medicamento)
        ->assertJsonPath('data.limits.0.max_per_dose', 25);
});
