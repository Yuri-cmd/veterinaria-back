<?php

use App\Modules\Privacy\Domain\BusinessDays;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

function hoyDeLima(): CarbonImmutable
{
    return CarbonImmutable::parse(CarbonImmutable::now('America/Lima')->toDateString());
}

/** @return array<string, mixed> */
function solicitudValida(string $cliente, array $override = []): array
{
    return ['client_id' => $cliente, 'type' => 'access', 'channel' => 'in_person', 'received_on' => hoyDeLima()->toDateString(), 'detail' => 'Quiere saber qué datos suyos tiene la clínica', 'identity_check' => 'document_seen', ...$override];
}

function clienteDe($test, string $paciente): string
{
    return collect($test->getJson("/api/v1/patients/{$paciente}")->json('data.owners'))->firstWhere('is_primary', true)['client_id'];
}

it('ARCO: registra la solicitud con su código, plazo en días hábiles y una tarea para atenderla', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $this->actingAs($clinica['recepcion']);
    $cliente = clienteDe($this, $paciente);
    $this->actingAs($clinica['admin']);

    $respuesta = $this->postJson('/api/v1/privacy-requests', solicitudValida($cliente))->assertCreated()
        ->assertJsonPath('data.code', sprintf('SOL-%d-000001', now()->year))->assertJsonPath('data.status', 'received')->assertJsonPath('data.client.name', 'José Pérez Quispe')
        ->assertJsonPath('data.due_on', BusinessDays::add(hoyDeLima(), 20)->toDateString())->assertJsonPath('data.days_left', 20)->assertJsonPath('data.overdue', false);

    $id = $respuesta->json('data.id');
    $tarea = DB::table('tasks')->where('dedupe_key', "privacy:{$id}")->first();
    expect($tarea)->not->toBeNull()->and($tarea->type)->toBe('privacy.request')->and($tarea->assignee_role)->toBe('clinic_admin')->and($tarea->status)->toBe('open');

    // Rectificación, cancelación y oposición tienen 10 días hábiles.
    $this->postJson('/api/v1/privacy-requests', solicitudValida($cliente, ['type' => 'rectification']))->assertCreated()
        ->assertJsonPath('data.due_on', BusinessDays::add(hoyDeLima(), 10)->toDateString());
});

it('ARCO: valida lo que se pide y no acepta fechas futuras ni clientes que no existen', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $this->actingAs($clinica['recepcion']);
    $cliente = clienteDe($this, $paciente);
    $this->actingAs($clinica['admin']);

    $this->postJson('/api/v1/privacy-requests', [])->assertUnprocessable()->assertJsonValidationErrors(['client_id', 'type', 'channel', 'received_on', 'detail', 'identity_check']);
    $this->postJson('/api/v1/privacy-requests', solicitudValida($cliente, ['detail' => 'corto']))->assertUnprocessable()->assertJsonValidationErrors('detail');
    $this->postJson('/api/v1/privacy-requests', solicitudValida($cliente, ['type' => 'todo']))->assertUnprocessable()->assertJsonValidationErrors('type');
    $this->postJson('/api/v1/privacy-requests', solicitudValida($cliente, ['received_on' => hoyDeLima()->addDays(3)->toDateString()]))->assertUnprocessable()->assertJsonValidationErrors('received_on');
    $this->postJson('/api/v1/privacy-requests', solicitudValida(str_repeat('0', 26)))->assertUnprocessable()->assertJsonValidationErrors('client_id');
});

it('ARCO: una solicitud vencida se marca y se ordena primero', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $this->actingAs($clinica['recepcion']);
    $cliente = clienteDe($this, $paciente);
    $this->actingAs($clinica['admin']);
    $this->postJson('/api/v1/privacy-requests', solicitudValida($cliente))->assertCreated();
    $vieja = $this->postJson('/api/v1/privacy-requests', solicitudValida($cliente, ['type' => 'opposition', 'received_on' => hoyDeLima()->subDays(40)->toDateString()]))->assertCreated()
        ->assertJsonPath('data.overdue', true);
    expect($vieja->json('data.days_left'))->toBeLessThan(0);

    $lista = $this->getJson('/api/v1/privacy-requests')->assertOk()->assertJsonCount(2, 'data');
    expect($lista->json('data.0.id'))->toBe($vieja->json('data.id'));
});

it('ARCO: atender o rechazar exige dejar por escrito qué se hizo y cierra la tarea', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $this->actingAs($clinica['recepcion']);
    $cliente = clienteDe($this, $paciente);
    $this->actingAs($clinica['admin']);
    $creada = $this->postJson('/api/v1/privacy-requests', solicitudValida($cliente))->assertCreated();
    $id = $creada->json('data.id');

    $revision = $this->postJson("/api/v1/privacy-requests/{$id}/status", ['to' => 'in_review', 'lock_version' => $creada->json('data.lock_version')])->assertOk()
        ->assertJsonPath('data.status', 'in_review');
    $this->postJson("/api/v1/privacy-requests/{$id}/status", ['to' => 'fulfilled', 'lock_version' => $revision->json('data.lock_version')])->assertUnprocessable()->assertJsonValidationErrors('resolution');
    $this->postJson("/api/v1/privacy-requests/{$id}/status", ['to' => 'rejected', 'resolution' => 'no', 'lock_version' => $revision->json('data.lock_version')])->assertUnprocessable()->assertJsonValidationErrors('resolution');

    $cerrada = $this->postJson("/api/v1/privacy-requests/{$id}/status", ['to' => 'fulfilled', 'resolution' => 'Se le entregó copia de sus datos por correo', 'lock_version' => $revision->json('data.lock_version')])->assertOk()
        ->assertJsonPath('data.status', 'fulfilled')->assertJsonPath('data.days_left', null)->assertJsonPath('data.resolved_by', $clinica['admin']->name);
    expect($cerrada->json('data.resolved_at'))->not->toBeNull()
        ->and(DB::table('tasks')->where('dedupe_key', "privacy:{$id}")->value('status'))->not->toBe('open');

    // Una solicitud cerrada no vuelve a abrirse.
    $this->postJson("/api/v1/privacy-requests/{$id}/status", ['to' => 'in_review', 'lock_version' => $cerrada->json('data.lock_version')])->assertStatus(409);
});

it('ARCO: si otra persona la cambió antes, se avisa en vez de pisar el cambio', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $this->actingAs($clinica['recepcion']);
    $cliente = clienteDe($this, $paciente);
    $this->actingAs($clinica['admin']);
    $creada = $this->postJson('/api/v1/privacy-requests', solicitudValida($cliente))->assertCreated();
    $id = $creada->json('data.id');

    $this->postJson("/api/v1/privacy-requests/{$id}/status", ['to' => 'in_review', 'lock_version' => $creada->json('data.lock_version')])->assertOk();
    $this->postJson("/api/v1/privacy-requests/{$id}/status", ['to' => 'withdrawn', 'lock_version' => $creada->json('data.lock_version')])->assertStatus(409);
});

it('ARCO: la lista filtra por estado y por cliente', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $this->actingAs($clinica['recepcion']);
    $cliente = clienteDe($this, $paciente);
    $this->actingAs($clinica['admin']);
    $abierta = $this->postJson('/api/v1/privacy-requests', solicitudValida($cliente))->assertCreated()->json('data');
    $retirada = $this->postJson('/api/v1/privacy-requests', solicitudValida($cliente, ['type' => 'cancellation']))->assertCreated()->json('data');
    $this->postJson("/api/v1/privacy-requests/{$retirada['id']}/status", ['to' => 'withdrawn', 'lock_version' => $retirada['lock_version']])->assertOk();

    $this->getJson('/api/v1/privacy-requests')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $abierta['id']);
    $this->getJson('/api/v1/privacy-requests?state=closed')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $retirada['id']);
    $this->getJson('/api/v1/privacy-requests?state=all')->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/privacy-requests?state=all&client_id='.str_repeat('0', 26))->assertOk()->assertJsonCount(0, 'data');
});

it('ARCO: solo quien administra privacidad registra y atiende; el auditor consulta; recepción no ve nada', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $this->actingAs($clinica['recepcion']);
    $cliente = clienteDe($this, $paciente);
    $this->getJson('/api/v1/privacy-requests')->assertForbidden();
    $this->postJson('/api/v1/privacy-requests', solicitudValida($cliente))->assertForbidden();

    $this->actingAs($clinica['admin']);
    $id = $this->postJson('/api/v1/privacy-requests', solicitudValida($cliente))->assertCreated()->json('data.id');

    $auditor = personaConRol($clinica, 'auditor@alfa.test', 'auditor');
    $this->actingAs($auditor);
    $this->getJson('/api/v1/privacy-requests')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/privacy-requests/{$id}")->assertOk();
    $this->postJson('/api/v1/privacy-requests', solicitudValida($cliente))->assertForbidden();
    $this->postJson("/api/v1/privacy-requests/{$id}/status", ['to' => 'in_review', 'lock_version' => 0])->assertForbidden();
});

it('ARCO: la bitácora guarda el tipo y las fechas, no lo que dijo la persona ni lo que se resolvió', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $this->actingAs($clinica['recepcion']);
    $cliente = clienteDe($this, $paciente);
    $this->actingAs($clinica['admin']);
    $creada = $this->postJson('/api/v1/privacy-requests', solicitudValida($cliente, ['detail' => 'Texto muy particular del cliente', 'requester_name' => 'Representante Secreto']))->assertCreated();
    $id = $creada->json('data.id');
    $this->postJson("/api/v1/privacy-requests/{$id}/status", ['to' => 'rejected', 'resolution' => 'Resolución muy particular del caso', 'lock_version' => $creada->json('data.lock_version')])->assertOk();

    $bitacora = DB::table('audit_logs')->where('auditable_id', $id)->get();
    expect($bitacora->pluck('action')->all())->toContain('privacy.request_created');
    $todo = json_encode($bitacora);
    expect($todo)->not->toContain('Texto muy particular')->not->toContain('Representante Secreto')->not->toContain('Resolución muy particular');
});

it('ARCO: el historial del cliente muestra sus solicitudes solo a quien puede verlas', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $this->actingAs($clinica['recepcion']);
    $cliente = clienteDe($this, $paciente);
    $this->getJson("/api/v1/clients/{$cliente}/history")->assertOk()->assertJsonPath('data.privacy_requests', null);

    $this->actingAs($clinica['admin']);
    $this->postJson('/api/v1/privacy-requests', solicitudValida($cliente))->assertCreated();
    $this->getJson("/api/v1/clients/{$cliente}/history")->assertOk()->assertJsonPath('data.privacy_requests.0.status', 'received')->assertJsonPath('data.privacy_requests.0.overdue', false);
});

it('ARCO: los tipos de derecho traen su plazo, que se puede cambiar por configuración', function (): void {
    [$clinica] = clinicaConPaciente($this);
    $this->actingAs($clinica['admin']);
    config(['privacy.deadlines.access' => 15]);

    $tipos = collect($this->getJson('/api/v1/privacy-requests/types')->assertOk()->json('data'));
    expect($tipos->pluck('code')->all())->toBe(['access', 'rectification', 'cancellation', 'opposition'])->and($tipos->firstWhere('code', 'access')['term_days'])->toBe(15);
});
