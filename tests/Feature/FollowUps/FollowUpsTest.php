<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

function diaEnLima(int $dias = 0): string
{
    return now('America/Lima')->addDays($dias)->toDateString();
}

/** @return array<string, mixed> */
function seguimientoDe(string $paciente, array $extra = []): array
{
    return ['patient_id' => $paciente, 'type' => 'llamada', 'reason' => 'Revisar si volvió a vomitar', 'due_on' => diaEnLima(2), 'assignee' => 'receptionist', ...$extra];
}

it('crea el seguimiento con su tarea en la bandeja y lo liga a la consulta que lo originó', function (): void {
    [, $paciente, , $admision] = clinicaDeConsulta($this);
    $consulta = $this->postJson('/api/v1/clinical/encounters', ['admission_id' => $admision])->assertSuccessful()->json('data.id');

    $id = $this->postJson('/api/v1/follow-ups', seguimientoDe($paciente, ['source_type' => 'encounter', 'source_id' => $consulta]))
        ->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.type_label', 'Llamada')->json('data.id');

    expect(DB::table('tasks')->where('dedupe_key', "followup:{$id}")->value('assignee_role'))->toBe('receptionist')
        ->and(DB::table('audit_logs')->get()->toJson())->not->toContain('volvió a vomitar');
    $this->postJson('/api/v1/follow-ups', seguimientoDe($paciente, ['source_type' => 'encounter', 'source_id' => str_repeat('0', 26)]))
        ->assertStatus(422)->assertJsonPath('code', 'invalid_source');
});

it('un mensaje enviado no completa el control: hace falta respuesta o evaluación', function (): void {
    [, $paciente] = clinicaDeConsulta($this);
    $id = $this->postJson('/api/v1/follow-ups', seguimientoDe($paciente))->assertCreated()->json('data.id');
    $cerrar = ['result' => 'resolved', 'note' => 'Todo en orden'];

    $this->postJson("/api/v1/follow-ups/{$id}/events", ['kind' => 'message', 'channel' => 'whatsapp'])->assertOk();
    $this->postJson("/api/v1/follow-ups/{$id}/events", ['kind' => 'contact', 'channel' => 'phone', 'reached' => false])->assertOk();
    $this->postJson("/api/v1/follow-ups/{$id}/close", $cerrar)->assertStatus(422)->assertJsonPath('code', 'no_evidence');

    $this->postJson("/api/v1/follow-ups/{$id}/events", ['kind' => 'contact', 'channel' => 'phone', 'reached' => true, 'note' => 'Come bien'])->assertOk();
    $this->postJson("/api/v1/follow-ups/{$id}/close", $cerrar)->assertOk()->assertJsonPath('data.status', 'done')->assertJsonCount(4, 'data.events');

    expect(DB::table('tasks')->where('dedupe_key', "followup:{$id}")->value('status'))->toBe('done');
    $this->postJson("/api/v1/follow-ups/{$id}/events", ['kind' => 'note', 'note' => 'Tarde'])->assertStatus(409);
});

it('recepción registra contactos pero no la evaluación profesional', function (): void {
    [$clinica, $paciente] = clinicaDeConsulta($this);
    $id = $this->postJson('/api/v1/follow-ups', seguimientoDe($paciente))->assertCreated()->json('data.id');
    $this->actingAs(personaConRol($clinica, 'llamadas@alfa.test', 'receptionist'));

    $this->postJson("/api/v1/follow-ups/{$id}/events", ['kind' => 'assessment', 'note' => 'Mejoría'])->assertForbidden();
    $this->postJson("/api/v1/follow-ups/{$id}/events", ['kind' => 'contact', 'channel' => 'phone', 'reached' => true])->assertOk();
});

it('reprogramar deja el rastro y mueve la tarea; los vencidos se marcan', function (): void {
    [, $paciente] = clinicaDeConsulta($this);
    $id = $this->postJson('/api/v1/follow-ups', seguimientoDe($paciente))->assertCreated()->json('data.id');

    $this->postJson("/api/v1/follow-ups/{$id}/reschedule", ['due_on' => diaEnLima(5), 'reason' => 'El tutor viaja'])
        ->assertOk()->assertJsonPath('data.due_on', diaEnLima(5))->assertJsonPath('data.events.0.kind', 'rescheduled');
    expect(DB::table('tasks')->where('dedupe_key', "followup:{$id}")->whereIn('status', ['open', 'in_progress'])->count())->toBe(1);

    DB::table('follow_ups')->where('id', $id)->update(['due_on' => diaEnLima(-1)]);
    expect($this->getJson('/api/v1/follow-ups')->assertOk()->json('data.0.overdue'))->toBeTrue();
});

it('no programa a un fallecido y otra clínica no ve nada', function (): void {
    [, $paciente] = clinicaDeConsulta($this);
    $id = $this->postJson('/api/v1/follow-ups', seguimientoDe($paciente))->assertCreated()->json('data.id');
    DB::table('patients')->where('id', $paciente)->update(['status' => 'deceased']);
    expect($this->getJson('/api/v1/follow-ups')->json('data'))->toBe([]);
    $this->postJson('/api/v1/follow-ups', seguimientoDe($paciente))->assertStatus(409);

    $otra = clinicaConPaciente($this, '20100070970', 'beta')[0];
    $this->actingAs(personaConRol($otra, 'director@beta.test', 'medical_director'));
    expect($this->getJson('/api/v1/follow-ups')->assertOk()->json('data'))->toBe([]);
    $this->getJson("/api/v1/follow-ups/{$id}")->assertNotFound();
    $this->postJson('/api/v1/follow-ups', seguimientoDe($paciente))->assertNotFound();
});

it('envía el correo al titular desde el seguimiento, lo anota y no lo repite', function (): void {
    Mail::fake();
    [, $paciente] = clinicaDeConsulta($this);
    $id = $this->postJson('/api/v1/follow-ups', seguimientoDe($paciente))->assertCreated()->json('data.id');
    $mensaje = ['message' => 'Cuéntanos cómo sigue comiendo desde ayer.'];

    $this->postJson("/api/v1/follow-ups/{$id}/message", $mensaje)->assertOk()
        ->assertJsonPath('data.events.0.kind', 'message')->assertJsonPath('data.events.0.delivery', 'Enviado por correo');
    $this->postJson("/api/v1/follow-ups/{$id}/message", $mensaje)->assertStatus(409)->assertJsonPath('code', 'already_sent');

    expect(DB::table('outbound_messages')->where('template', 'follow_up_message')->count())->toBe(1)
        ->and(DB::table('audit_logs')->get()->toJson())->not->toContain('sigue comiendo');
    // Enviar no es haber hablado: el control sigue sin poder darse por hecho.
    $this->postJson("/api/v1/follow-ups/{$id}/close", ['result' => 'resolved', 'note' => 'Todo en orden'])->assertStatus(422);
});

it('sin correo registrado no envía nada y lo explica', function (): void {
    [, $paciente] = clinicaDeConsulta($this);
    $id = $this->postJson('/api/v1/follow-ups', seguimientoDe($paciente))->assertCreated()->json('data.id');
    DB::table('client_contacts')->where('type', 'email')->delete();

    $this->postJson("/api/v1/follow-ups/{$id}/message", ['message' => 'Cuéntanos cómo sigue.'])->assertStatus(422)->assertJsonPath('code', 'recipient_unavailable');
    expect(DB::table('outbound_messages')->count())->toBe(0);
});

it('admite fotos del control en el seguimiento, solo del mismo paciente', function (): void {
    Storage::fake('local');
    [, $paciente] = clinicaDeConsulta($this);
    $id = $this->postJson('/api/v1/follow-ups', seguimientoDe($paciente))->assertCreated()->json('data.id');
    $subir = fn (string $seguimiento) => $this->post('/api/v1/documents/attachments', [
        'patient_id' => $paciente, 'follow_up_id' => $seguimiento, 'category' => 'photo', 'file' => UploadedFile::fake()->image('herida.jpg'),
    ], ['Accept' => 'application/json']);

    $subir($id)->assertCreated()->assertJsonPath('data.follow_up_id', $id);
    $subir(str_repeat('0', 26))->assertNotFound();
    $this->getJson("/api/v1/documents/attachments?patient_id={$paciente}&follow_up_id={$id}")->assertOk()->assertJsonCount(1, 'data');
});
