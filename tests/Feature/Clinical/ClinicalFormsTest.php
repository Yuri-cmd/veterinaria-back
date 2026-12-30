<?php

use Illuminate\Support\Facades\DB;

/** Como dirección médica crea un formulario y deja la consulta de un perro abierta, atendida por el veterinario. */
function consultaConFormulario($test, array $extra = []): array
{
    [$clinica, , $vet, $admision] = clinicaDeConsulta($test);
    $director = personaConRol($clinica, 'direccion@alfa.test', 'medical_director');
    $form = $test->actingAs($director)->postJson('/api/v1/clinical/forms', $extra + [
        'name' => 'Control del perro', 'species' => ['dog'], 'kinds' => [],
        'fields' => [
            ['label' => 'Perímetro abdominal', 'type' => 'number', 'unit' => 'cm', 'required' => true],
            ['label' => 'Pelaje', 'type' => 'choice', 'options' => ['Brillante', 'Opaco']],
            ['label' => 'Come solo', 'type' => 'yesno'],
        ],
    ])->assertCreated()->json('data');
    $consulta = $test->actingAs($vet)->postJson('/api/v1/clinical/encounters', ['admission_id' => $admision])->assertCreated()->json('data');

    return [$clinica, $director, $vet, $form, $consulta];
}

it('la consulta muestra los campos que aplican y guarda lo respondido con su etiqueta', function (): void {
    [, , , $form, $consulta] = consultaConFormulario($this);
    [$perimetro, $pelaje] = [$form['id'].'.'.$form['fields'][0]['key'], $form['id'].'.'.$form['fields'][1]['key']];

    expect($consulta['forms'])->toHaveCount(1)->and($consulta['forms'][0]['fields'])->toHaveCount(3)
        ->and($consulta['missing'])->toContain('Completa «Perímetro abdominal» en «Control del perro».');

    $guardada = $this->patchJson("/api/v1/clinical/encounters/{$consulta['id']}", ['lock_version' => $consulta['lock_version'], 'fields' => [$perimetro => '42,5', $pelaje => 'Opaco']])
        ->assertOk()->json('data');

    expect($guardada['forms'][0]['fields'][0]['value'])->toBe('42.5')->and($guardada['forms'][0]['fields'][1]['value'])->toBe('Opaco')
        ->and($guardada['missing'])->not->toContain('Completa «Perímetro abdominal» en «Control del perro».')
        ->and(DB::table('audit_logs')->where('new_values', 'like', '%42.5%')->exists())->toBeFalse();

    $vacia = $this->patchJson("/api/v1/clinical/encounters/{$consulta['id']}", ['lock_version' => $guardada['lock_version'], 'fields' => [$pelaje => '']])->assertOk()->json('data');
    expect($vacia['forms'][0]['fields'][1]['value'])->toBeNull();
});

it('rechaza valores que no corresponden al tipo y campos que no son de la consulta', function (): void {
    [, , , $form, $consulta] = consultaConFormulario($this);
    $url = "/api/v1/clinical/encounters/{$consulta['id']}";

    foreach ([[0, 'mucho'], [1, 'Verde'], [2, 'quizás']] as [$indice, $valor]) {
        $this->patchJson($url, ['lock_version' => $consulta['lock_version'], 'fields' => [$form['id'].'.'.$form['fields'][$indice]['key'] => $valor]])->assertStatus(422);
    }
    $this->patchJson($url, ['lock_version' => $consulta['lock_version'], 'fields' => [$form['id'].'.otro' => 'x']])->assertStatus(422);
});

it('no aparece si la especie, el tipo o la especialidad no coinciden', function (array $alcance): void {
    [, , , , $consulta] = consultaConFormulario($this, $alcance);

    expect($consulta['forms'])->toBe([]);
})->with([
    'otra especie' => [['species' => ['cat']]],
    'otro tipo de consulta' => [['kinds' => ['emergency']]],
    'especialidad que no tiene' => [['specialty_code' => 'dermatologia']],
]);

it('lo respondido sigue legible aunque el formulario cambie o se desactive', function (): void {
    [, $director, $vet, $form, $consulta] = consultaConFormulario($this);
    $this->patchJson("/api/v1/clinical/encounters/{$consulta['id']}", ['lock_version' => $consulta['lock_version'], 'fields' => [$form['id'].'.'.$form['fields'][0]['key'] => '40']])->assertOk();

    $this->actingAs($director)->patchJson("/api/v1/clinical/forms/{$form['id']}", [
        'name' => 'Otro nombre', 'species' => [], 'kinds' => [], 'is_active' => false, 'fields' => [['label' => 'Nuevo dato', 'type' => 'text']],
    ])->assertOk();

    $hoja = $this->actingAs($vet)->getJson("/api/v1/clinical/encounters/{$consulta['id']}")->assertOk()->json('data.forms');
    expect($hoja)->toHaveCount(1)->and($hoja[0]['name'])->toBe('Control del perro')
        ->and($hoja[0]['fields'][0])->toMatchArray(['label' => 'Perímetro abdominal', 'unit' => 'cm', 'value' => '40']);
});

it('solo la dirección médica los administra y otra clínica no los ve', function (): void {
    [, , $vet, $form] = consultaConFormulario($this);
    $this->actingAs($vet)->getJson('/api/v1/clinical/forms')->assertForbidden();

    $beta = clinicaConPaciente($this, '20100070970', 'beta')[0];
    $this->actingAs(personaConRol($beta, 'direccion@beta.test', 'medical_director'));
    $this->getJson('/api/v1/clinical/forms')->assertOk()->assertJsonCount(0, 'data');
    $this->patchJson("/api/v1/clinical/forms/{$form['id']}", ['name' => 'Ajeno', 'species' => [], 'kinds' => [], 'fields' => [['label' => 'Dato', 'type' => 'text']]])->assertNotFound();
});
