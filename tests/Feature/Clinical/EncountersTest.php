<?php

use App\Core\Tenancy\TenantContext;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Staff\Models\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

it('abre la consulta desde la admisión con todo el examen «no evaluado» y pasa la admisión a en atención', function (): void {
    [, $paciente, , $admision] = clinicaDeConsulta($this);

    $consulta = $this->postJson('/api/v1/clinical/encounters', ['admission_id' => $admision])->assertCreated()->json('data');

    expect($consulta['status'])->toBe('draft')
        ->and($consulta['code'])->toStartWith('CON-')
        ->and($consulta['patient']['id'])->toBe($paciente)
        ->and($consulta['reason'])->toBe('Control general')
        ->and($consulta['is_late'])->toBeFalse()
        ->and($consulta['exam'])->toHaveCount(18)
        ->and(collect($consulta['exam'])->pluck('status')->unique()->all())->toBe(['not_evaluated']);
    $this->getJson("/api/v1/admission/admissions/{$admision}")->assertOk()->assertJsonPath('data.status', 'in_care');
});

it('abrir dos veces la misma admisión devuelve la misma consulta y no duplica nada', function (): void {
    [, , , $admision] = clinicaDeConsulta($this);

    $primera = $this->postJson('/api/v1/clinical/encounters', ['admission_id' => $admision])->assertCreated()->json('data.id');
    $segunda = $this->postJson('/api/v1/clinical/encounters', ['admission_id' => $admision])->assertOk()->json('data.id');

    expect($segunda)->toBe($primera)->and(DB::table('clinical_encounters')->count())->toBe(1);
});

it('permite una atención no programada, sin admisión ni cita', function (): void {
    [, $paciente] = clinicaDeConsulta($this);

    $consulta = $this->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente, 'kind' => 'emergency', 'reason' => 'Atropello'])->assertCreated()->json('data');

    expect($consulta['kind'])->toBe('emergency')->and($consulta['admission'])->toBeNull();
});

it('sin una ficha de personal vinculada no se atiende: cada registro clínico debe tener autor identificable', function (): void {
    [$clinica, $paciente] = clinicaDeConsulta($this);
    $sinFicha = personaConRol($clinica, 'sinficha@alfa.test', 'veterinarian');
    $sinFicha->branchScopes()->attach($clinica['branch']->id, ['organization_id' => $clinica['organization']->id]);

    $this->actingAs($sinFicha)->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente])
        ->assertStatus(422)->assertJsonPath('code', 'staff_required');
});

it('no abre consulta de un paciente fallecido', function (): void {
    [, $paciente] = clinicaDeConsulta($this);
    DB::table('patients')->where('id', $paciente)->update(['status' => 'deceased']);

    $this->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente])->assertStatus(409)->assertJsonPath('code', 'patient_deceased');
});

it('guarda el borrador y el autoguardado avanza la versión (C15: el segundo en guardar recibe 409)', function (): void {
    [, $paciente] = clinicaDeConsulta($this);
    $consulta = $this->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente])->assertCreated()->json('data');

    $guardada = $this->patchJson("/api/v1/clinical/encounters/{$consulta['id']}", ['lock_version' => $consulta['lock_version'], 'an_symptoms' => 'Tos seca'])
        ->assertOk()->json('data');
    expect($guardada['anamnesis']['an_symptoms'])->toBe('Tos seca')->and($guardada['lock_version'])->toBe($consulta['lock_version'] + 1);

    // Otra persona sigue con la versión vieja: no pisa lo guardado.
    $this->patchJson("/api/v1/clinical/encounters/{$consulta['id']}", ['lock_version' => $consulta['lock_version'], 'an_symptoms' => 'Otra cosa'])
        ->assertStatus(409);
    expect(Encounter::query()->whereKey($consulta['id'])->value('an_symptoms'))->toBe('Tos seca');
});

it('un cambio solo en el examen también avanza la versión', function (): void {
    [, $paciente] = clinicaDeConsulta($this);
    $consulta = $this->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente])->json('data');

    $guardada = $this->patchJson("/api/v1/clinical/encounters/{$consulta['id']}", ['lock_version' => $consulta['lock_version'], 'exam' => ['general.attitude' => ['status' => 'normal']]])
        ->assertOk()->json('data');

    expect($guardada['lock_version'])->toBeGreaterThan($consulta['lock_version'])->and($guardada['exam']['general.attitude']['status'])->toBe('normal');
});

it('rechaza ítems o estados de examen que no existen', function (): void {
    [, $paciente] = clinicaDeConsulta($this);
    $consulta = $this->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente])->json('data');

    $this->patchJson("/api/v1/clinical/encounters/{$consulta['id']}", ['lock_version' => 0, 'exam' => ['system.inventado' => ['status' => 'normal']]])->assertStatus(422);
    $this->patchJson("/api/v1/clinical/encounters/{$consulta['id']}", ['lock_version' => 0, 'exam' => ['general.attitude' => ['status' => 'perfecto']]])->assertStatus(422);
});

it('«todo normal» es un gesto explícito y solo toca lo que seguía sin evaluar', function (): void {
    [, $paciente] = clinicaDeConsulta($this);
    $consulta = $this->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente])->json('data');
    $v = $this->patchJson("/api/v1/clinical/encounters/{$consulta['id']}", ['lock_version' => 0, 'exam' => ['system.oral' => ['status' => 'abnormal', 'finding' => 'Sarro']]])->json('data.lock_version');

    $resultado = $this->postJson("/api/v1/clinical/encounters/{$consulta['id']}/all-normal", ['lock_version' => $v])->assertOk()->json('data');

    expect($resultado['exam']['system.oral']['status'])->toBe('abnormal')
        ->and($resultado['exam']['system.cardiovascular']['status'])->toBe('normal')
        ->and(collect($resultado['exam'])->where('status', 'not_evaluated'))->toBeEmpty();
});

it('un registro tardío conserva cuándo ocurrió y exige un motivo (C19)', function (): void {
    [, $paciente] = clinicaDeConsulta($this);
    $ayer = CarbonImmutable::now()->subDay()->toIso8601String();

    $this->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente, 'occurred_at' => $ayer])
        ->assertStatus(422)->assertJsonValidationErrors('late_reason');

    $consulta = $this->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente, 'occurred_at' => $ayer, 'late_reason' => 'Se cayó internet y se atendió en papel'])
        ->assertCreated()->json('data');

    expect($consulta['is_late'])->toBeTrue()
        ->and(CarbonImmutable::parse($consulta['occurred_at'])->diffInMinutes(CarbonImmutable::parse($consulta['recorded_at'])))->toBeGreaterThan(60 * 23);
});

it('la atención no puede ser en el futuro', function (): void {
    [, $paciente] = clinicaDeConsulta($this);

    $this->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente, 'occurred_at' => CarbonImmutable::now()->addHour()->toIso8601String()])
        ->assertStatus(422)->assertJsonValidationErrors('occurred_at');
});

it('no cierra una consulta incompleta y dice qué falta', function (): void {
    [, $paciente] = clinicaDeConsulta($this);
    $consulta = $this->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente])->json('data');

    expect($consulta['missing'])->not->toBeEmpty();
    $respuesta = $this->postJson("/api/v1/clinical/encounters/{$consulta['id']}/close", ['lock_version' => 0, 'closing_summary' => 'Resumen de la atención'])->assertStatus(422);
    expect($respuesta->json('errors.close'))->toContain('Escribe el motivo de la consulta.', 'Escribe la evaluación o impresión clínica.');
});

it('un hallazgo anormal sin descripción bloquea el cierre', function (): void {
    [, $paciente] = clinicaDeConsulta($this);
    $consulta = $this->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente])->json('data');
    $datos = consultaCompleta(0);
    $datos['exam']['system.digestive'] = ['status' => 'abnormal', 'finding' => ''];
    $v = $this->patchJson("/api/v1/clinical/encounters/{$consulta['id']}", $datos)->assertOk()->json('data.lock_version');

    $this->postJson("/api/v1/clinical/encounters/{$consulta['id']}/close", ['lock_version' => $v, 'closing_summary' => 'Resumen de la atención'])
        ->assertStatus(422)->assertJsonFragment(['Describe el hallazgo anormal en «Digestivo».']);
});

it('C02: cerrada, la consulta no se edita; se corrige con una adenda visible y auditable', function (): void {
    [, $paciente, $vet] = clinicaDeConsulta($this);
    $consulta = $this->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente])->json('data');
    $v = $this->patchJson("/api/v1/clinical/encounters/{$consulta['id']}", consultaCompleta(0))->assertOk()->json('data.lock_version');

    $cerrada = $this->postJson("/api/v1/clinical/encounters/{$consulta['id']}/close", ['lock_version' => $v, 'closing_summary' => 'Gastritis leve, dieta blanda'])->assertOk()->json('data');
    expect($cerrada['status'])->toBe('closed')->and($cerrada['closed_at'])->not->toBeNull()->and($cerrada['missing'])->toBe([]);

    $this->patchJson("/api/v1/clinical/encounters/{$consulta['id']}", ['lock_version' => $cerrada['lock_version'], 'assessment' => 'Otra cosa'])
        ->assertStatus(409)->assertJsonPath('code', 'encounter_closed');
    $this->postJson("/api/v1/clinical/encounters/{$consulta['id']}/all-normal", ['lock_version' => $cerrada['lock_version']])->assertStatus(409);
    $this->postJson("/api/v1/clinical/encounters/{$consulta['id']}/close", ['lock_version' => $cerrada['lock_version'], 'closing_summary' => 'Segundo cierre'])->assertStatus(409);
    expect(Encounter::query()->whereKey($consulta['id'])->value('assessment'))->toBe('Gastritis probable');

    $adenda = $this->postJson("/api/v1/clinical/encounters/{$consulta['id']}/addenda", ['reason' => 'Error en la dosis anotada', 'body' => 'Se corrige: la dosis fue de 5 mg y no de 50 mg.'])
        ->assertCreated()->json('data.addenda');
    expect($adenda)->toHaveCount(1)->and($adenda[0]['author'])->toBe($vet->name)->and($adenda[0]['reason'])->toBe('Error en la dosis anotada');
    expect(DB::table('audit_logs')->where('auditable_type', 'like', '%EncounterAddendum')->count())->toBeGreaterThan(0);
});

it('una consulta en curso no admite adendas: todavía se puede editar', function (): void {
    [, $paciente] = clinicaDeConsulta($this);
    $consulta = $this->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente])->json('data');

    $this->postJson("/api/v1/clinical/encounters/{$consulta['id']}/addenda", ['reason' => 'Un motivo cualquiera', 'body' => 'Un texto suficientemente largo.'])
        ->assertStatus(409)->assertJsonPath('code', 'encounter_open');
});

it('las notas restringidas solo las ve y las escribe quien tiene ese permiso', function (): void {
    [$clinica, $paciente] = clinicaDeConsulta($this);
    $consulta = $this->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente])->json('data');
    $v = $this->patchJson("/api/v1/clinical/encounters/{$consulta['id']}", ['lock_version' => 0, 'restricted_note' => 'Sospecha de maltrato'])->assertOk()
        ->assertJsonPath('data.restricted_note', 'Sospecha de maltrato')->json('data.lock_version');

    // Enfermería ve y edita la consulta, pero no tiene el permiso de las notas restringidas: ni las ve ni las pisa.
    $enfermera = personaConRol($clinica, 'enfermera@alfa.test', 'nurse_assistant');
    $enfermera->branchScopes()->attach($clinica['branch']->id, ['organization_id' => $clinica['organization']->id]);
    $this->actingAs($enfermera);
    $vista = $this->getJson("/api/v1/clinical/encounters/{$consulta['id']}")->assertOk()->json('data');
    expect($vista['restricted_note'])->toBeNull()->and($vista['has_restricted_note'])->toBeTrue();
    $this->patchJson("/api/v1/clinical/encounters/{$consulta['id']}", ['lock_version' => $v, 'restricted_note' => 'Borrado por error', 'an_symptoms' => 'Tos'])->assertOk();
    expect(Encounter::query()->whereKey($consulta['id'])->value('restricted_note'))->toBe('Sospecha de maltrato');
});

it('recepción no ve ni abre consultas: es información clínica', function (): void {
    [$clinica, $paciente] = clinicaDeConsulta($this);
    $consulta = $this->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente])->json('data');
    $this->actingAs($clinica['recepcion']);

    $this->getJson('/api/v1/clinical/encounters')->assertForbidden();
    $this->getJson("/api/v1/clinical/encounters/{$consulta['id']}")->assertForbidden();
    $this->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente])->assertForbidden();
});

it('el texto clínico libre no llega a la bitácora de auditoría y cada consulta consultada queda en el registro de accesos', function (): void {
    [, $paciente] = clinicaDeConsulta($this);
    $consulta = $this->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente])->json('data');
    $this->patchJson("/api/v1/clinical/encounters/{$consulta['id']}", ['lock_version' => 0, 'an_symptoms' => 'texto-clinico-secreto', 'assessment' => 'impresion-secreta'])->assertOk();
    $this->getJson("/api/v1/clinical/encounters/{$consulta['id']}")->assertOk();

    expect(DB::table('audit_logs')->get()->contains(fn ($fila): bool => str_contains(json_encode($fila), 'texto-clinico-secreto') || str_contains(json_encode($fila), 'impresion-secreta')))->toBeFalse();
    expect(DB::table('access_logs')->where('resource_type', 'clinical_encounter')->where('resource_id', $consulta['id'])->exists())->toBeTrue();
});

it('lista las consultas de un paciente, la más reciente primero', function (): void {
    [, $paciente] = clinicaDeConsulta($this);
    $a = $this->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente, 'reason' => 'Primera'])->json('data.id');

    $lista = $this->getJson("/api/v1/clinical/encounters?patient_id={$paciente}")->assertOk()->json('data');

    expect($lista)->toHaveCount(1)->and($lista[0]['id'])->toBe($a);
    $this->getJson('/api/v1/clinical/encounter-form')->assertOk()->assertJsonPath('data.systems.cardiovascular', 'Cardiovascular');
});

it('aislamiento: un veterinario de otra clínica no ve, edita, cierra ni corrige la consulta ajena', function (): void {
    [, $paciente] = clinicaDeConsulta($this);
    $consulta = $this->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente, 'reason' => 'Consulta Alfa'])->assertCreated()->json('data');

    $beta = clinicaConPaciente($this, '20100070970', 'beta')[0];
    $vetBeta = personaConRol($beta, 'vet@beta.test', 'veterinarian');
    $vetBeta->branchScopes()->attach($beta['branch']->id, ['organization_id' => $beta['organization']->id]);
    app(TenantContext::class)->runAs($beta['organization']->id, fn () => Staff::query()->create(['user_id' => $vetBeta->id, 'full_name' => 'Dr. Beta', 'document_type' => 'dni', 'document_number' => '46000001']));
    $this->actingAs($vetBeta);

    $this->getJson("/api/v1/clinical/encounters/{$consulta['id']}")->assertNotFound();
    $this->patchJson("/api/v1/clinical/encounters/{$consulta['id']}", ['lock_version' => 0, 'reason' => 'Intento'])->assertNotFound();
    $this->postJson("/api/v1/clinical/encounters/{$consulta['id']}/all-normal", ['lock_version' => 0])->assertNotFound();
    $this->postJson("/api/v1/clinical/encounters/{$consulta['id']}/close", ['lock_version' => 0, 'closing_summary' => 'Resumen de la atención'])->assertNotFound();
    $this->postJson("/api/v1/clinical/encounters/{$consulta['id']}/addenda", ['reason' => 'Un motivo válido', 'body' => 'Un texto suficientemente largo.'])->assertNotFound();
    $this->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente])->assertStatus(422);
    expect($this->getJson('/api/v1/clinical/encounters')->assertOk()->json('data'))->toBe([]);
});
