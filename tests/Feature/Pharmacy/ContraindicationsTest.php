<?php

use Illuminate\Support\Facades\DB;

/** Deja una receta de amoxicilina en borrador y, como dirección médica, la regla «amoxicilina / insuficiencia renal». */
function recetaContraindicada($test, string $antecedente = 'Insuficiencia renal crónica', string $tipo = 'chronic'): array
{
    [$clinica, $paciente, $vet] = clinicaDeConsulta($test);
    conCredencial($clinica, $vet);
    conPeso($clinica, $paciente, 10);
    $test->postJson("/api/v1/patients/{$paciente}/history", ['kind' => $tipo, 'title' => $antecedente, 'source' => 'owner'])->assertCreated();
    $borrador = $test->postJson('/api/v1/pharmacy/prescriptions', ['patient_id' => $paciente, 'items' => [lineaDeAmoxicilina()]])->assertCreated()->json('data');
    $director = personaConRol($clinica, 'direccion@alfa.test', 'medical_director');
    $test->actingAs($director)->postJson('/api/v1/pharmacy/contraindications', ['active_ingredient' => 'Amoxicilina', 'condition' => 'insuficiencia renal', 'aliases' => ['enfermedad renal']])->assertCreated();

    return [$clinica, $paciente, $vet, $borrador, $director];
}

it('bloquea la emisión con una condición crónica contraindicada y exige un motivo (R4)', function (): void {
    [, , $vet, $borrador] = recetaContraindicada($this);
    $url = "/api/v1/pharmacy/prescriptions/{$borrador['id']}/issue";

    $bloqueo = $this->actingAs($vet)->postJson($url, ['lock_version' => $borrador['lock_version']])->assertStatus(422)->assertJsonPath('code', 'safety_block');
    expect($bloqueo->json('conflicts.0.matched'))->toBe('Insuficiencia renal crónica')->and($bloqueo->json('conflicts.0.condition'))->toBe('insuficiencia renal');

    $emitida = $this->postJson($url, ['lock_version' => $borrador['lock_version'], 'overrides' => [['medication_id' => lineaDeAmoxicilina()['medication_id'], 'reason' => 'No hay alternativa; se controla creatinina']]])->assertOk()->json('data');

    expect($emitida['contraindication_overrides'])->toBe(1)->and($emitida['allergy_overrides'])->toBe(0)
        ->and(DB::table('contraindication_overrides')->count())->toBe(1)
        ->and(DB::table('audit_logs')->where('new_values', 'like', '%creatinina%')->exists())->toBeFalse();
});

it('reconoce la condición por otro nombre y avisa antes de emitir', function (): void {
    [, $paciente, $vet] = recetaContraindicada($this, 'Enfermedad renal estadio 2');

    $avisos = $this->actingAs($vet)->getJson("/api/v1/pharmacy/dose-context?patient_id={$paciente}")->assertOk()->json('data.contraindications');
    expect($avisos[lineaDeAmoxicilina()['medication_id']])->toContain('Enfermedad renal estadio 2');
});

it('no bloquea si el antecedente no es crónico o la condición es otra', function (string $antecedente, string $tipo): void {
    [, , $vet, $borrador] = recetaContraindicada($this, $antecedente, $tipo);

    $this->actingAs($vet)->postJson("/api/v1/pharmacy/prescriptions/{$borrador['id']}/issue", ['lock_version' => $borrador['lock_version']])->assertOk();
})->with([
    'quirúrgico' => ['Insuficiencia renal crónica', 'surgical'],
    'otra condición' => ['Insuficiencia cardíaca', 'chronic'],
]);

it('solo la dirección médica administra las reglas y no admite repetidas', function (): void {
    [, , $vet, , $director] = recetaContraindicada($this);
    $regla = ['active_ingredient' => 'amoxicilina', 'condition' => 'Insuficiencia Renal'];

    $this->actingAs($vet)->getJson('/api/v1/pharmacy/contraindications')->assertForbidden();
    $this->actingAs($director)->postJson('/api/v1/pharmacy/contraindications', $regla)->assertStatus(422)->assertJsonPath('code', 'contraindication_duplicate');

    $id = $this->getJson('/api/v1/pharmacy/contraindications')->assertOk()->json('data.0.id');
    $this->deleteJson("/api/v1/pharmacy/contraindications/{$id}")->assertNoContent();
    $this->getJson('/api/v1/pharmacy/contraindications')->assertJsonCount(0, 'data');
});

it('las reglas de una clínica no se ven ni se tocan desde otra', function (): void {
    recetaContraindicada($this);
    $id = $this->getJson('/api/v1/pharmacy/contraindications')->json('data.0.id');
    $beta = clinicaConPaciente($this, '20100070970', 'beta')[0];

    $this->actingAs(personaConRol($beta, 'direccion@beta.test', 'medical_director'));
    $this->getJson('/api/v1/pharmacy/contraindications')->assertOk()->assertJsonCount(0, 'data');
    $this->deleteJson("/api/v1/pharmacy/contraindications/{$id}")->assertNotFound();
});
