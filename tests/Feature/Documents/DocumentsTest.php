<?php

use App\Models\User;
use App\Modules\Documents\Models\DocumentTemplate;
use App\Modules\Patients\Models\PatientOwner;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

const FIRMA = 'data:image/png;base64,iVBORw0KGgo=';

function plantilla(string $nombre): string
{
    return (string) DocumentTemplate::query()->where('name', $nombre)->value('id');
}

/** @return array{0: array<string, mixed>, 1: string, 2: User, 3: array<string, mixed>} */
function consentimientoEmitido(mixed $test): array
{
    [$clinica, $paciente, $vet] = clinicaDeConsulta($test);
    conCredencial($clinica, $vet);
    $borrador = $test->postJson('/api/v1/documents/records', ['patient_id' => $paciente, 'template_id' => plantilla('Consentimiento de atención')])->assertCreated()->json('data');
    $emitido = $test->postJson("/api/v1/documents/records/{$borrador['id']}/issue", ['lock_version' => $borrador['lock_version']])->assertOk()->json('data');

    return [$clinica, $paciente, $vet, $emitido];
}

it('crea el borrador con los datos del paciente y al emitir lo numera y sella', function (): void {
    [, $paciente, , $emitido] = consentimientoEmitido($this);

    expect($emitido['status'])->toBe('issued')
        ->and($emitido['code'])->toStartWith('DOC-')
        ->and($emitido['body'])->not->toContain('{{')
        ->and($emitido['content_hash'])->toBe(hash('sha256', $emitido['code']."\n".$emitido['title']."\n".$emitido['body']));
    $lista = $this->getJson("/api/v1/documents/records?patient_id={$paciente}")->assertOk()->json('data');
    expect($lista['documents'])->toHaveCount(1)->and($lista['signers'])->not->toBeEmpty();
    $this->patchJson("/api/v1/documents/records/{$emitido['id']}", ['body' => 'Cambiado', 'lock_version' => $emitido['lock_version']])->assertStatus(409);
    $this->deleteJson("/api/v1/documents/records/{$emitido['id']}")->assertStatus(409);
});

it('solo firma quien puede autorizar, deja la evidencia y no la escribe en la bitácora', function (): void {
    [, $paciente, , $emitido] = consentimientoEmitido($this);
    $titular = (string) PatientOwner::query()->where('patient_id', $paciente)->value('client_id');

    $this->postJson("/api/v1/documents/records/{$emitido['id']}/sign", ['client_id' => str_repeat('0', 26), 'image' => FIRMA])->assertStatus(422);
    $this->postJson("/api/v1/documents/records/{$emitido['id']}/sign", ['client_id' => $titular, 'image' => 'data:text/html;base64,AAAA'])->assertStatus(422);
    $firmado = $this->postJson("/api/v1/documents/records/{$emitido['id']}/sign", ['client_id' => $titular, 'image' => FIRMA])->assertOk()->json('data');

    expect($firmado['status'])->toBe('signed')->and($firmado['signature']['image'])->toBe(FIRMA)
        ->and(DB::table('document_signatures')->value('content_hash'))->toBe($firmado['content_hash']);
    $this->postJson("/api/v1/documents/records/{$emitido['id']}/sign", ['client_id' => $titular, 'image' => FIRMA])->assertStatus(409);
    expect(DB::table('audit_logs')->get()->toJson())->not->toContain('iVBORw0KGgo')->not->toContain('Autorizo la evaluación');
});

it('anula con motivo y sustituye conservando el original', function (): void {
    [, , , $emitido] = consentimientoEmitido($this);

    $copia = $this->postJson("/api/v1/documents/records/{$emitido['id']}/replace")->assertCreated()->json('data');
    expect($copia['status'])->toBe('draft')->and($copia['replaces_id'])->toBe($emitido['id']);
    $nuevo = $this->postJson("/api/v1/documents/records/{$copia['id']}/issue", ['lock_version' => $copia['lock_version']])->assertOk()->json('data');
    expect($nuevo['code'])->not->toBe($emitido['code'])
        ->and($this->getJson("/api/v1/documents/records/{$emitido['id']}")->json('data.status'))->toBe('superseded');

    $this->postJson("/api/v1/documents/records/{$nuevo['id']}/void", ['reason' => 'x'])->assertStatus(422);
    $this->postJson("/api/v1/documents/records/{$nuevo['id']}/void", ['reason' => 'Se firmó el equivocado'])->assertOk()->assertJsonPath('data.status', 'void');
});

it('editar una plantilla crea una versión y no cambia los documentos ya hechos', function (): void {
    [$clinica, , , $emitido] = consentimientoEmitido($this);
    $this->actingAs(personaConRol($clinica, 'director@alfa.test', 'medical_director'));
    $id = plantilla('Consentimiento de atención');

    $this->patchJson("/api/v1/documents/templates/{$id}", ['body' => 'Texto nuevo {{paciente}}'])->assertOk()->assertJsonPath('data.version', 2);
    expect($this->getJson("/api/v1/documents/records/{$emitido['id']}")->json('data.body'))->toBe($emitido['body'])
        ->and(DB::table('document_template_versions')->where('template_id', $id)->count())->toBe(2);
    $this->postJson('/api/v1/documents/templates', ['name' => 'Consentimiento de atención', 'category' => 'consent', 'body' => 'x'])->assertStatus(422);
});

it('un certificado clínico exige credencial y los campos pendientes impiden emitir', function (): void {
    [, $paciente] = clinicaDeConsulta($this);
    $borrador = $this->postJson('/api/v1/documents/records', ['patient_id' => $paciente, 'template_id' => plantilla('Certificado de defunción')])->assertCreated()->json('data');
    $this->postJson("/api/v1/documents/records/{$borrador['id']}/issue", ['lock_version' => 0])->assertStatus(422)->assertJsonPath('code', 'credential_required');
});
