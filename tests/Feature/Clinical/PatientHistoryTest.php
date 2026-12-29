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

/** Dos consultas del mismo paciente: una cerrada con diagnóstico y otra en curso, de otro tipo y de otro día. */
function pacienteConHistoria(mixed $test): array
{
    [$clinica, $paciente, $vet] = clinicaDeConsulta($test);
    $primera = $test->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente, 'reason' => 'Vómitos', 'kind' => 'general'])->assertCreated()->json('data.id');
    $test->postJson("/api/v1/clinical/encounters/{$primera}/diagnoses", ['diagnosis_id' => (string) Diagnosis::query()->where('name', 'Gastritis')->value('id'), 'type' => 'confirmed'])->assertCreated();
    $test->postJson("/api/v1/clinical/encounters/{$primera}/vitals", ['weight_kg' => 12.5, 'heart_rate' => 100])->assertCreated();
    $test->patchJson("/api/v1/clinical/encounters/{$primera}", consultaCompleta(0))->assertOk();
    $version = Encounter::query()->whereKey($primera)->value('lock_version');
    $test->postJson("/api/v1/clinical/encounters/{$primera}/close", ['lock_version' => $version, 'closing_summary' => 'Dieta blanda'])->assertOk();
    Encounter::query()->whereKey($primera)->update(['occurred_at' => now()->subDays(40)]);
    $segunda = $test->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente, 'reason' => 'Control', 'kind' => 'follow_up'])->assertCreated()->json('data.id');

    return [$clinica, $paciente, $vet, $primera, $segunda];
}

it('muestra la línea de tiempo del paciente, la más reciente primero, con sus diagnósticos', function (): void {
    [, $paciente, , $primera, $segunda] = pacienteConHistoria($this);

    $historia = $this->getJson("/api/v1/clinical/patients/{$paciente}/history")->assertOk()->json('data');

    expect($historia['total'])->toBe(2)
        ->and(collect($historia['encounters'])->pluck('id')->all())->toBe([$segunda, $primera])
        ->and($historia['encounters'][1]['diagnoses'][0]['name'])->toBe('Gastritis')
        ->and($historia['encounters'][1]['staff'])->toBe('Dra. Sofía Martínez')
        ->and($historia['patient']['id'])->toBe($paciente)
        ->and($historia['latest_vitals']['heart_rate'])->toBe(100)
        ->and($historia['weights'])->toHaveCount(1)
        ->and($historia['weights'][0]['weight_kg'])->toBe(12.5);
});

it('filtra por tipo, estado, fechas y diagnóstico (también por sinónimo)', function (): void {
    [, $paciente, , $primera, $segunda] = pacienteConHistoria($this);
    $ids = fn (string $query): array => collect($this->getJson("/api/v1/clinical/patients/{$paciente}/history?{$query}")->assertOk()->json('data.encounters'))->pluck('id')->all();

    expect($ids('kind=follow_up'))->toBe([$segunda])
        ->and($ids('status=closed'))->toBe([$primera])
        ->and($ids('diagnosis=gastritis'))->toBe([$primera])
        ->and($ids('from='.now()->subDays(7)->toDateString()))->toBe([$segunda])
        ->and($ids('to='.now()->subDays(30)->toDateString()))->toBe([$primera])
        ->and($ids('diagnosis=leptospirosis'))->toBe([]);
    $this->getJson("/api/v1/clinical/patients/{$paciente}/history?kind=inventado")->assertStatus(422);
    $this->getJson("/api/v1/clinical/patients/{$paciente}/history?from=2027-02-10&to=2027-02-01")->assertStatus(422);
});

it('filtra por profesional y ofrece solo los que atendieron al paciente', function (): void {
    [, $paciente, , $primera, $segunda] = pacienteConHistoria($this);
    $historia = $this->getJson("/api/v1/clinical/patients/{$paciente}/history")->assertOk()->json('data');
    $staff = $historia['staff_options'];

    expect($staff)->toHaveCount(1)->and($staff[0]['name'])->toBe('Dra. Sofía Martínez');
    $ids = collect($this->getJson("/api/v1/clinical/patients/{$paciente}/history?staff_id={$staff[0]['id']}")->json('data.encounters'))->pluck('id')->all();
    expect($ids)->toBe([$segunda, $primera]);
    expect($this->getJson("/api/v1/clinical/patients/{$paciente}/history?staff_id=otro")->json('data.encounters'))->toBe([]);
});

it('exporta solo consultas cerradas, exige un motivo, deja constancia y no incluye notas restringidas', function (): void {
    [, $paciente, , $primera] = pacienteConHistoria($this);
    Encounter::query()->whereKey($primera)->update(['restricted_note' => 'nota-restringida-secreta']);
    $url = "/api/v1/clinical/patients/{$paciente}/history/export";

    $this->postJson($url, [])->assertStatus(422)->assertJsonValidationErrors('reason');
    $data = $this->postJson($url, ['reason' => 'Traslado a otra clínica'])->assertOk()->json('data');

    expect($data['encounters'])->toHaveCount(1)
        ->and($data['encounters'][0]['id'])->toBe($primera)
        ->and($data['encounters'][0]['diagnoses'][0]['diagnosis']['name'])->toBe('Gastritis')
        ->and($data['reason'])->toBe('Traslado a otra clínica')
        ->and(json_encode($data))->not->toContain('nota-restringida-secreta');
    $log = DB::table('access_logs')->where('action', 'export')->where('resource_id', $paciente)->first();
    expect($log->reason)->toBe('Traslado a otra clínica')->and($log->resource_type)->toBe('patient_history');
});

it('exportar sin consultas cerradas, o con las de otro paciente, avisa y no deja constancia', function (): void {
    [, $paciente, , , $segunda] = pacienteConHistoria($this);
    $this->postJson("/api/v1/clinical/patients/{$paciente}/history/export", ['reason' => 'Revisión', 'encounter_ids' => [$segunda]])->assertStatus(422)->assertJsonPath('code', 'nothing_to_export');
    expect(DB::table('access_logs')->where('action', 'export')->count())->toBe(0);
});

it('consultar la historia queda en el registro de accesos y recepción no la ve', function (): void {
    [$clinica, $paciente] = pacienteConHistoria($this);
    $this->getJson("/api/v1/clinical/patients/{$paciente}/history")->assertOk();

    expect(DB::table('access_logs')->where('resource_type', 'patient_history')->where('resource_id', $paciente)->exists())->toBeTrue();
    $this->actingAs($clinica['recepcion']);
    $this->getJson("/api/v1/clinical/patients/{$paciente}/history")->assertForbidden();
    $this->postJson("/api/v1/clinical/patients/{$paciente}/history/export", ['reason' => 'Revisión'])->assertForbidden();
});

it('aislamiento: otra clínica no ve la historia de un paciente ajeno', function (): void {
    [, $paciente] = pacienteConHistoria($this);
    $beta = clinicaConPaciente($this, '20100070970', 'beta')[0];
    $vetBeta = personaConRol($beta, 'vet@beta.test', 'veterinarian');
    $vetBeta->branchScopes()->attach($beta['branch']->id, ['organization_id' => $beta['organization']->id]);
    app(TenantContext::class)->runAs($beta['organization']->id, fn () => Staff::query()->create(['user_id' => $vetBeta->id, 'full_name' => 'Dr. Beta', 'document_type' => 'dni', 'document_number' => '46000001']));
    $this->actingAs($vetBeta);

    $this->getJson("/api/v1/clinical/patients/{$paciente}/history")->assertNotFound();
});

it('muestra la medicación activa con su última toma y deja fuera lo vencido, anulado o sin receta emitida', function (): void {
    [, $paciente, , $receta] = recetaEmitida($this);
    $item = $receta['items'][0]['id'];

    $antes = $this->getJson("/api/v1/clinical/patients/{$paciente}/history")->assertOk()->json('data.active_medications');
    expect($antes)->toHaveCount(1)
        ->and($antes[0]['medication'])->toBe('Amoxicilina')
        ->and($antes[0]['prescription_code'])->toBe($receta['code'])
        ->and($antes[0]['frequency_hours'])->toBe(12)
        ->and($antes[0]['last_administration'])->toBeNull();

    $this->postJson("/api/v1/pharmacy/prescriptions/{$receta['id']}/administrations", ['prescription_item_id' => $item, 'status' => 'given', 'administered_at' => now()->subMinutes(5)->toIso8601String(), 'dose_amount' => 200, 'dose_unit' => 'mg', 'route' => 'oral'])->assertCreated();
    $tras = $this->getJson("/api/v1/clinical/patients/{$paciente}/history")->assertOk()->json('data.active_medications');
    expect($tras[0]['last_administration']['status'])->toBe('given');

    DB::table('prescriptions')->where('id', $receta['id'])->update(['issued_at' => now()->subDays(8)]);
    expect($this->getJson("/api/v1/clinical/patients/{$paciente}/history")->json('data.active_medications'))->toBe([]);

    DB::table('prescriptions')->where('id', $receta['id'])->update(['issued_at' => now()->subDay()]);
    $this->postJson("/api/v1/pharmacy/prescriptions/{$receta['id']}/void", ['lock_version' => DB::table('prescriptions')->where('id', $receta['id'])->value('lock_version'), 'reason' => 'Error de dosis'])->assertOk();
    expect($this->getJson("/api/v1/clinical/patients/{$paciente}/history")->json('data.active_medications'))->toBe([]);
});

it('lista las recetas emitidas y anuladas como eventos, sin borradores, y respeta los filtros', function (): void {
    [, $paciente, , $receta] = recetaEmitida($this);
    $this->postJson('/api/v1/pharmacy/prescriptions', ['patient_id' => $paciente, 'items' => [lineaDeAmoxicilina()]])->assertCreated();
    $eventos = fn (string $query = ''): array => $this->getJson("/api/v1/clinical/patients/{$paciente}/history?{$query}")->assertOk()->json('data.prescriptions');

    expect($eventos())->toHaveCount(1)
        ->and($eventos()[0]['code'])->toBe($receta['code'])
        ->and($eventos()[0]['medications'])->toBe(['Amoxicilina'])
        ->and($eventos('kind=general'))->toBe([])
        ->and($eventos('diagnosis=gastritis'))->toBe([])
        ->and($eventos('to=2020-01-01'))->toBe([]);

    $this->postJson("/api/v1/pharmacy/prescriptions/{$receta['id']}/void", ['lock_version' => $receta['lock_version'], 'reason' => 'Error de dosis'])->assertOk();
    expect($eventos()[0]['status'])->toBe('void');
});

it('incluye en la línea de tiempo los documentos emitidos, sin borradores, y las recetas vigentes en la exportación', function (): void {
    [, $paciente, , $receta] = recetaEmitida($this);
    $plantilla = collect($this->getJson('/api/v1/documents/templates')->assertOk()->json('data'))->firstWhere('name', 'Constancia de atención')['id'];
    $crear = fn (): array => $this->postJson('/api/v1/documents/records', ['template_id' => $plantilla, 'patient_id' => $paciente])->assertCreated()->json('data');
    $borrador = $crear();
    $crear();
    $emitido = $this->postJson("/api/v1/documents/records/{$borrador['id']}/issue", ['lock_version' => $borrador['lock_version']])->assertOk()->json('data');

    $url = "/api/v1/clinical/patients/{$paciente}/history";
    $documentos = $this->getJson($url)->assertOk()->json('data.documents');
    expect($documentos)->toHaveCount(1)->and($documentos[0]['code'])->toBe($emitido['code']);
    expect($this->getJson("{$url}?diagnosis=gastritis")->json('data.documents'))->toBe([]);

    $consulta = $this->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente])->assertSuccessful()->json('data');
    $this->patchJson("/api/v1/clinical/encounters/{$consulta['id']}", consultaCompleta(0))->assertOk();
    $version = Encounter::query()->whereKey($consulta['id'])->value('lock_version');
    $this->postJson("/api/v1/clinical/encounters/{$consulta['id']}/close", ['lock_version' => $version, 'closing_summary' => 'Control en una semana'])->assertOk();
    // La receta se hizo fuera de una consulta: sale al exportar la historia completa.
    $exportada = $this->postJson("{$url}/export", ['reason' => 'El tutor pide copia de la historia'])->assertOk()->json('data.prescriptions');
    expect($exportada)->toHaveCount(1)->and($exportada[0]['code'])->toBe($receta['code'])->and($exportada[0]['items'][0]['medication'])->toBe('Amoxicilina');
});
