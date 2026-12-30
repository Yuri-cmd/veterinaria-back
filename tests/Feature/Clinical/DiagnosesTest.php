<?php

use App\Core\Tenancy\TenantContext;
use App\Modules\Clinical\Models\Diagnosis;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Staff\Models\Staff;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

/** Consulta abierta de un perro y el id de un diagnóstico del catálogo por nombre. */
function consultaAbierta(mixed $test): array
{
    [$clinica, $paciente, $vet] = clinicaDeConsulta($test);
    $consulta = $test->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente, 'reason' => 'Vómitos'])->assertCreated()->json('data');

    return [$clinica, $paciente, $vet, $consulta['id']];
}

function diagnosticoDe(string $nombre): string
{
    return (string) Diagnosis::query()->where('name', $nombre)->value('id');
}

it('cada clínica arranca con un catálogo de diagnósticos frecuentes', function (): void {
    consultaAbierta($this);

    $lista = $this->getJson('/api/v1/clinical/diagnoses?search=gastro')->assertOk()->json('data');

    $gastroenteritis = collect($lista)->firstWhere('name', 'Gastroenteritis');
    expect($lista)->not->toBeEmpty()->and($gastroenteritis['synonyms'])->toContain('Diarrea');
    // Buscar por sinónimo y filtrar por especie: la rinotraqueítis felina no se ofrece para un perro.
    expect(collect($this->getJson('/api/v1/clinical/diagnoses?search=moquillo&species=dog')->json('data'))->pluck('name')->all())->toContain('Moquillo canino');
    expect($this->getJson('/api/v1/clinical/diagnoses?search=rinotraqueitis&species=dog')->json('data'))->toBe([]);
});

it('el veterinario anota un diagnóstico presuntivo y uno confirmado, que pasa a los problemas del paciente', function (): void {
    [, $paciente, , $consulta] = consultaAbierta($this);

    $this->postJson("/api/v1/clinical/encounters/{$consulta}/diagnoses", ['diagnosis_id' => diagnosticoDe('Gastritis'), 'type' => 'presumptive', 'note' => 'Por el cuadro'])->assertCreated();
    $detalle = $this->postJson("/api/v1/clinical/encounters/{$consulta}/diagnoses", ['diagnosis_id' => diagnosticoDe('Gastroenteritis'), 'type' => 'confirmed', 'is_primary' => true])
        ->assertCreated()->json('data');

    expect($detalle['diagnoses'])->toHaveCount(2)
        ->and(collect($detalle['diagnoses'])->firstWhere('is_primary', true)['diagnosis']['name'])->toBe('Gastroenteritis');
    $problemas = $this->getJson("/api/v1/clinical/patients/{$paciente}/problems")->assertOk()->json('data');
    expect($problemas)->toHaveCount(1)->and($problemas[0]['diagnosis']['name'])->toBe('Gastroenteritis')->and($problemas[0]['status'])->toBe('active');
    // Anotar un diagnóstico no abre nada más: ni recetas ni órdenes.
    expect(DB::table('encounter_diagnoses')->count())->toBe(2)->and(DB::table('patient_diagnoses')->count())->toBe(1);
});

it('no repite un diagnóstico en la misma consulta ni ofrece uno de otra especie o desactivado', function (): void {
    [, , , $consulta] = consultaAbierta($this);
    $url = "/api/v1/clinical/encounters/{$consulta}/diagnoses";
    $this->postJson($url, ['diagnosis_id' => diagnosticoDe('Gastritis'), 'type' => 'presumptive'])->assertCreated();

    $this->postJson($url, ['diagnosis_id' => diagnosticoDe('Gastritis'), 'type' => 'differential'])->assertStatus(422)->assertJsonValidationErrors('diagnosis_id');
    $this->postJson($url, ['diagnosis_id' => diagnosticoDe('Rinotraqueítis felina'), 'type' => 'presumptive'])->assertStatus(422)
        ->assertJsonPath('errors.diagnosis_id.0', 'Ese diagnóstico no aplica a la especie de este paciente.');
    Diagnosis::query()->where('name', 'Pancreatitis')->update(['is_active' => false]);
    $this->postJson($url, ['diagnosis_id' => diagnosticoDe('Pancreatitis'), 'type' => 'presumptive'])->assertStatus(422)->assertJsonValidationErrors('diagnosis_id');
});

it('enfermería anota presuntivos pero no confirma: confirmar es una validación profesional', function (): void {
    [$clinica, , , $consulta] = consultaAbierta($this);
    $enfermera = personaConRol($clinica, 'enfermera@alfa.test', 'nurse_assistant');
    $enfermera->branchScopes()->attach($clinica['branch']->id, ['organization_id' => $clinica['organization']->id]);
    $this->actingAs($enfermera);
    $url = "/api/v1/clinical/encounters/{$consulta}/diagnoses";

    $this->postJson($url, ['diagnosis_id' => diagnosticoDe('Gastritis'), 'type' => 'confirmed'])->assertForbidden()->assertJsonPath('code', 'diagnosis_validation_required');
    $this->postJson($url, ['diagnosis_id' => diagnosticoDe('Gastritis'), 'type' => 'presumptive'])->assertCreated();
    $fila = DB::table('encounter_diagnoses')->value('id');
    $this->patchJson("{$url}/{$fila}", ['type' => 'confirmed'])->assertForbidden();
    expect(DB::table('patient_diagnoses')->count())->toBe(0);
});

it('cambiar el tipo, marcar el principal y quitar el diagnóstico en el borrador', function (): void {
    [, $paciente, , $consulta] = consultaAbierta($this);
    $url = "/api/v1/clinical/encounters/{$consulta}/diagnoses";
    $a = collect($this->postJson($url, ['diagnosis_id' => diagnosticoDe('Gastritis'), 'type' => 'presumptive'])->json('data.diagnoses'))->first()['id'];

    $this->patchJson("{$url}/{$a}", ['type' => 'confirmed', 'is_primary' => true])->assertOk()->assertJsonPath('data.diagnoses.0.type', 'confirmed');
    expect($this->getJson("/api/v1/clinical/patients/{$paciente}/problems")->json('data'))->toHaveCount(1);

    $this->deleteJson("{$url}/{$a}")->assertOk()->assertJsonPath('data.diagnoses', []);
    // El problema que abrió esta misma consulta deja de existir con ella.
    expect($this->getJson("/api/v1/clinical/patients/{$paciente}/problems")->json('data'))->toBe([]);
});

it('una consulta cerrada ya no admite cambios de diagnóstico', function (): void {
    [, , , $consulta] = consultaAbierta($this);
    $this->postJson("/api/v1/clinical/encounters/{$consulta}/diagnoses", ['diagnosis_id' => diagnosticoDe('Gastritis'), 'type' => 'presumptive'])->assertCreated();
    $this->patchJson("/api/v1/clinical/encounters/{$consulta}", consultaCompleta(0))->assertOk();
    $version = Encounter::query()->whereKey($consulta)->value('lock_version');
    $this->postJson("/api/v1/clinical/encounters/{$consulta}/close", ['lock_version' => $version, 'closing_summary' => 'Se indicó dieta blanda'])->assertOk();

    $this->postJson("/api/v1/clinical/encounters/{$consulta}/diagnoses", ['diagnosis_id' => diagnosticoDe('Gastroenteritis'), 'type' => 'presumptive'])
        ->assertStatus(409)->assertJsonPath('code', 'encounter_closed');
    $fila = DB::table('encounter_diagnoses')->value('id');
    $this->deleteJson("/api/v1/clinical/encounters/{$consulta}/diagnoses/{$fila}")->assertStatus(409);
});

it('un problema del paciente se resuelve y se reabre, sin duplicar el activo', function (): void {
    [, $paciente, , $consulta] = consultaAbierta($this);
    $this->postJson("/api/v1/clinical/encounters/{$consulta}/diagnoses", ['diagnosis_id' => diagnosticoDe('Gastroenteritis'), 'type' => 'confirmed'])->assertCreated();
    $problema = $this->getJson("/api/v1/clinical/patients/{$paciente}/problems")->json('data.0.id');

    $this->postJson("/api/v1/clinical/problems/{$problema}/resolve")->assertOk()->assertJsonPath('data.status', 'resolved');
    $this->postJson("/api/v1/clinical/problems/{$problema}/resolve")->assertStatus(409);
    $this->postJson("/api/v1/clinical/problems/{$problema}/reopen")->assertOk()->assertJsonPath('data.status', 'active')->assertJsonPath('data.resolved_on', null);
    $this->postJson("/api/v1/clinical/problems/{$problema}/reopen")->assertStatus(409);
});

it('la dirección médica administra el catálogo; desactiva o sustituye, nunca borra', function (): void {
    [$clinica, , $vet] = consultaAbierta($this);
    $director = personaConRol($clinica, 'director@alfa.test', 'medical_director');
    $director->branchScopes()->attach($clinica['branch']->id, ['organization_id' => $clinica['organization']->id]);

    $this->postJson('/api/v1/clinical/diagnoses', ['name' => 'Gripe canina', 'classification' => 'respiratory', 'risk' => 'low'])->assertForbidden();
    $this->actingAs($director);
    $nuevo = $this->postJson('/api/v1/clinical/diagnoses', ['name' => 'Gripe canina', 'classification' => 'respiratory', 'risk' => 'low', 'species' => ['dog'], 'synonyms' => ['Influenza canina']])
        ->assertCreated()->json('data');
    expect($nuevo['species'])->toBe(['dog'])->and($nuevo['is_active'])->toBeTrue();
    $this->postJson('/api/v1/clinical/diagnoses', ['name' => 'gripe CANINA', 'classification' => 'respiratory', 'risk' => 'low'])->assertStatus(422)->assertJsonPath('code', 'diagnosis_duplicate');

    $this->patchJson("/api/v1/clinical/diagnoses/{$nuevo['id']}", ['replaced_by' => $nuevo['id']])->assertStatus(422);
    $this->patchJson("/api/v1/clinical/diagnoses/{$nuevo['id']}", ['replaced_by' => diagnosticoDe('Tos de las perreras')])->assertOk()
        ->assertJsonPath('data.is_active', false)->assertJsonPath('data.replaced_by', diagnosticoDe('Tos de las perreras'));
    expect(collect($this->getJson('/api/v1/clinical/diagnoses?search=gripe')->json('data'))->pluck('name')->all())->toBe([])
        ->and(collect($this->getJson('/api/v1/clinical/diagnoses?search=gripe&all=1')->json('data'))->pluck('name')->all())->toBe(['Gripe canina']);
    expect(Diagnosis::query()->where('name', 'Gripe canina')->exists())->toBeTrue();
});

it('registra signos vitales dentro de la consulta junto a los del triaje, y el peso entra a la curva', function (): void {
    [, $paciente, , $consulta] = consultaAbierta($this);

    $detalle = $this->postJson("/api/v1/clinical/encounters/{$consulta}/vitals", ['weight_kg' => 12.4, 'temperature_c' => 39.1, 'heart_rate' => 110, 'note' => 'Algo inquieto'])
        ->assertCreated()->json('data');

    expect($detalle['vitals'])->toHaveCount(1)
        ->and($detalle['vitals'][0]['source'])->toBe('consulta')
        ->and($detalle['vitals'][0]['weight_kg'])->toBe(12.4)
        ->and($detalle['vitals'][0]['temperature_c'])->toBe(39.1);
    expect(DB::table('patient_weights')->where('patient_id', $paciente)->where('note', 'like', 'Consulta %')->count())->toBe(1);

    $this->postJson("/api/v1/clinical/encounters/{$consulta}/vitals", ['temperature_c' => 380])->assertStatus(422)->assertJsonValidationErrors('temperature_c');
    $this->postJson("/api/v1/clinical/encounters/{$consulta}/vitals", ['note' => 'Solo una nota'])->assertStatus(422);
});

it('los signos vitales del triaje de la misma admisión aparecen en la consulta', function (): void {
    [, , , $admision] = clinicaDeConsulta($this);
    $this->postJson("/api/v1/admission/admissions/{$admision}/vitals", ['weight_kg' => 8.2, 'heart_rate' => 90])->assertCreated();

    $consulta = $this->postJson('/api/v1/clinical/encounters', ['admission_id' => $admision])->assertCreated()->json('data');

    expect($consulta['vitals'])->toHaveCount(1)->and($consulta['vitals'][0]['source'])->toBe('triaje')->and($consulta['vitals'][0]['heart_rate'])->toBe(90);
});

it('una consulta cerrada no admite nuevos signos vitales', function (): void {
    [, , , $consulta] = consultaAbierta($this);
    $this->patchJson("/api/v1/clinical/encounters/{$consulta}", consultaCompleta(0))->assertOk();
    $version = Encounter::query()->whereKey($consulta)->value('lock_version');
    $this->postJson("/api/v1/clinical/encounters/{$consulta}/close", ['lock_version' => $version, 'closing_summary' => 'Se indicó dieta blanda'])->assertOk();

    $this->postJson("/api/v1/clinical/encounters/{$consulta}/vitals", ['heart_rate' => 100])->assertStatus(409)->assertJsonPath('code', 'encounter_closed');
});

it('la nota de un diagnóstico no llega a la bitácora de auditoría', function (): void {
    [, , , $consulta] = consultaAbierta($this);
    $this->postJson("/api/v1/clinical/encounters/{$consulta}/diagnoses", ['diagnosis_id' => diagnosticoDe('Gastritis'), 'type' => 'presumptive', 'note' => 'nota-diagnostica-secreta'])->assertCreated();

    expect(DB::table('audit_logs')->get()->contains(fn ($fila): bool => str_contains(json_encode($fila), 'nota-diagnostica-secreta')))->toBeFalse();
});

it('aislamiento: otra clínica no ve ni usa los diagnósticos ni las consultas ajenas', function (): void {
    [, $paciente, , $consulta] = consultaAbierta($this);
    $gastritisAlfa = diagnosticoDe('Gastritis');
    $this->postJson("/api/v1/clinical/encounters/{$consulta}/diagnoses", ['diagnosis_id' => $gastritisAlfa, 'type' => 'confirmed'])->assertCreated();
    $problema = $this->getJson("/api/v1/clinical/patients/{$paciente}/problems")->json('data.0.id');

    $beta = clinicaConPaciente($this, '20100070970', 'beta')[0];
    $vetBeta = personaConRol($beta, 'vet@beta.test', 'veterinarian');
    $vetBeta->branchScopes()->attach($beta['branch']->id, ['organization_id' => $beta['organization']->id]);
    app(TenantContext::class)->runAs($beta['organization']->id, fn () => Staff::query()->create(['user_id' => $vetBeta->id, 'full_name' => 'Dr. Beta', 'document_type' => 'dni', 'document_number' => '46000001']));
    $this->actingAs($vetBeta);

    $this->postJson("/api/v1/clinical/encounters/{$consulta}/diagnoses", ['diagnosis_id' => $gastritisAlfa, 'type' => 'presumptive'])->assertNotFound();
    $this->postJson("/api/v1/clinical/encounters/{$consulta}/vitals", ['heart_rate' => 100])->assertNotFound();
    $this->getJson("/api/v1/clinical/patients/{$paciente}/problems")->assertNotFound();
    $this->postJson("/api/v1/clinical/problems/{$problema}/resolve")->assertNotFound();
    $this->patchJson("/api/v1/clinical/diagnoses/{$gastritisAlfa}", ['is_active' => false])->assertForbidden();
    expect(collect($this->getJson('/api/v1/clinical/diagnoses?all=1')->assertOk()->json('data'))->pluck('id')->all())->not->toContain($gastritisAlfa);
});

it('al reactivar un diagnóstico sustituido deja de apuntar a su reemplazo', function (): void {
    [$clinica] = clinicaDeConsulta($this);
    $this->actingAs(personaConRol($clinica, 'directora@alfa.test', 'medical_director'));
    $crear = fn (string $nombre): string => $this->postJson('/api/v1/clinical/diagnoses', ['name' => $nombre, 'classification' => 'digestive', 'risk' => 'low'])->assertCreated()->json('data.id');
    $viejo = $crear('Cuadro antiguo');
    $nuevo = $crear('Cuadro nuevo');

    $this->patchJson("/api/v1/clinical/diagnoses/{$viejo}", ['is_active' => false, 'replaced_by' => $nuevo])->assertOk()->assertJsonPath('data.replaced_by', $nuevo);
    $this->patchJson("/api/v1/clinical/diagnoses/{$viejo}", ['is_active' => true])->assertOk()->assertJsonPath('data.replaced_by', null)->assertJsonPath('data.is_active', true);
});

it('el problema lleva la fecha de la clínica aunque en UTC ya sea el día siguiente', function (): void {
    $this->travelTo('2027-03-11 02:00:00 UTC'); // en Lima todavía es 10 de marzo
    [, $paciente, , $admision] = clinicaDeConsulta($this);
    $consulta = $this->postJson('/api/v1/clinical/encounters', ['admission_id' => $admision])->assertCreated()->json('data.id');
    $this->postJson("/api/v1/clinical/encounters/{$consulta}/diagnoses", ['diagnosis_id' => diagnosticoDe('Gastritis'), 'type' => 'confirmed'])->assertCreated();

    expect(substr((string) DB::table('patient_diagnoses')->where('patient_id', $paciente)->value('onset_date'), 0, 10))->toBe('2027-03-10');
});
