<?php

use App\Models\User;
use App\Modules\Documents\Models\DocumentTemplate;
use App\Modules\Patients\Models\PatientOwner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
    Storage::fake('local');
});

const FIRMA = 'data:image/png;base64,iVBORw0KGgo=';

/** PNG válido de 1×1, para que el PDF pueda dibujar la firma. */
const FIRMA_PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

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

it('una sede puede tener su propio texto; las demás siguen con el general y lo ya hecho no cambia', function (): void {
    [$clinica, $paciente, $vet] = clinicaDeConsulta($this);
    $id = plantilla('Constancia de atención');
    $crear = fn (): array => $this->postJson('/api/v1/documents/records', ['patient_id' => $paciente, 'template_id' => $id])->assertCreated()->json('data');
    $antes = $crear();

    $directora = personaConRol($clinica, 'directora@alfa.test', 'medical_director');
    $this->actingAs($directora);
    $url = "/api/v1/documents/templates/{$id}/branches/{$clinica['branch']->id}";
    $guardada = $this->putJson($url, ['body' => 'Texto de la sede para {{paciente}}.'])->assertOk()->json('data');
    expect($guardada['variants'])->toHaveCount(1)->and($guardada['variants'][0]['version'])->toBe(2)->and($guardada['body'])->not->toContain('Texto de la sede');

    $this->actingAs($vet);
    $propia = $crear();
    expect($propia['body'])->toStartWith('Texto de la sede para ')->and($propia['template_version'])->toBe(2);

    $this->actingAs($directora);
    // Cambiar el general no toca el texto de la sede ni repite número de versión.
    $general = $this->patchJson("/api/v1/documents/templates/{$id}", ['body' => 'Texto general nuevo.'])->assertOk()->json('data');
    expect($general['version'])->toBe(3);
    $this->actingAs($vet);
    expect($crear()['body'])->toStartWith('Texto de la sede');

    $this->actingAs($directora);
    $this->deleteJson($url)->assertOk()->assertJsonPath('data.variants', []);
    $this->actingAs($vet);
    expect($crear()['body'])->toBe('Texto general nuevo.');
    expect($this->getJson("/api/v1/documents/records/{$antes['id']}")->json('data.body'))->toContain('Se deja constancia')
        ->and($this->getJson("/api/v1/documents/records/{$propia['id']}")->json('data.body'))->toStartWith('Texto de la sede');
});

it('solo quien administra plantillas cambia el texto de una sede', function (): void {
    [$clinica] = clinicaDeConsulta($this);
    $this->putJson('/api/v1/documents/templates/'.plantilla('Constancia de atención')."/branches/{$clinica['branch']->id}", ['body' => 'Otro'])->assertForbidden();
});

it('al emitir archiva el PDF con su huella y entrega siempre esa misma copia', function (): void {
    [, , , $emitido] = consentimientoEmitido($this);
    $archivo = DB::table('document_files')->where('document_id', $emitido['id'])->sole();
    $copia = Storage::disk('local')->get($archivo->path);

    expect($archivo->kind)->toBe('issued')
        ->and($copia)->toStartWith('%PDF-')
        ->and($archivo->sha256)->toBe(hash('sha256', (string) $copia));
    $respuesta = $this->get("/api/v1/documents/records/{$emitido['id']}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($respuesta->getContent())->toBe($copia)
        ->and(DB::table('access_logs')->where('action', 'download')->where('resource_id', $emitido['id'])->count())->toBe(1);
});

it('al firmar guarda una segunda copia y conserva la primera', function (): void {
    [, $paciente, , $emitido] = consentimientoEmitido($this);
    $titular = (string) PatientOwner::query()->where('patient_id', $paciente)->value('client_id');
    $primera = DB::table('document_files')->where('document_id', $emitido['id'])->value('sha256');

    $this->postJson("/api/v1/documents/records/{$emitido['id']}/sign", ['client_id' => $titular, 'image' => FIRMA_PNG])->assertOk();

    $archivos = DB::table('document_files')->where('document_id', $emitido['id'])->pluck('sha256', 'kind');
    expect($archivos->keys()->sort()->values()->all())->toBe(['issued', 'signed'])
        ->and($archivos['issued'])->toBe($primera)
        ->and(hash('sha256', (string) $this->get("/api/v1/documents/records/{$emitido['id']}/pdf")->getContent()))->toBe($archivos['signed']);
});

it('un anulado se entrega marcado sin tocar lo archivado, y un borrador no tiene PDF', function (): void {
    [, $paciente, , $emitido] = consentimientoEmitido($this);
    $archivo = DB::table('document_files')->where('document_id', $emitido['id'])->sole();
    $this->postJson("/api/v1/documents/records/{$emitido['id']}/void", ['reason' => 'Se emitió por error'])->assertOk();

    $anulado = $this->get("/api/v1/documents/records/{$emitido['id']}/pdf")->assertOk()->getContent();
    expect(hash('sha256', (string) $anulado))->not->toBe($archivo->sha256)
        ->and(hash('sha256', (string) Storage::disk('local')->get($archivo->path)))->toBe($archivo->sha256);

    $borrador = $this->postJson('/api/v1/documents/records', ['patient_id' => $paciente, 'template_id' => plantilla('Consentimiento de atención')])->json('data');
    $this->getJson("/api/v1/documents/records/{$borrador['id']}/pdf")->assertStatus(409);
});

it('no entrega un PDF que fue alterado y genera el de los documentos anteriores al archivo', function (): void {
    [, , , $emitido] = consentimientoEmitido($this);
    Storage::disk('local')->put(DB::table('document_files')->value('path'), '%PDF-alterado');
    $this->getJson("/api/v1/documents/records/{$emitido['id']}/pdf")->assertStatus(409)->assertJsonPath('code', 'document_file_altered');

    DB::table('document_files')->delete();
    $this->get("/api/v1/documents/records/{$emitido['id']}/pdf")->assertOk();
    expect(DB::table('document_files')->count())->toBe(1);
});

it('quien no puede preparar documentos no descarga el PDF', function (): void {
    [$clinica, , , $emitido] = consentimientoEmitido($this);
    $this->actingAs(personaConRol($clinica, 'caja@alfa.test', 'auditor'));

    $this->getJson("/api/v1/documents/records/{$emitido['id']}/pdf")->assertForbidden();
});
