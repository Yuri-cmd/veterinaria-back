<?php

use App\Core\Messaging\Models\OutboundMessage;
use App\Core\Tenancy\TenantContext;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

/** Id del titular del paciente de la clínica de prueba. */
function titularDe($test, string $paciente): string
{
    return collect($test->getJson("/api/v1/patients/{$paciente}")->json('data.owners'))->firstWhere('is_primary', true)['client_id'];
}

it('el historial reúne mascotas, citas, avisos y consentimientos del cliente', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);
    $cliente = titularDe($this, $paciente);
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente))->assertCreated();
    app(TenantContext::class)->runAs($clinica['organization']->id, fn () => OutboundMessage::query()->create([
        'channel' => 'email', 'template' => 'appointment_reminder', 'idempotency_key' => 'test-1', 'client_id' => $cliente, 'patient_id' => $paciente,
        'status' => 'suppressed', 'suppression_reason' => 'Sin correo registrado', 'body' => 'Texto que no debe salir',
    ]));

    $respuesta = $this->getJson("/api/v1/clients/{$cliente}/history")->assertOk();
    $respuesta->assertJsonPath('data.pets.0.name', 'Max')->assertJsonPath('data.pets.0.is_primary', true)->assertJsonPath('data.pets.0.link_status', 'active')
        ->assertJsonPath('data.appointments.0.patient', 'Max')->assertJsonPath('data.appointments.0.service', 'Consulta general')->assertJsonPath('data.appointments.0.status', 'pending')->assertJsonPath('data.appointments.0.status_label', 'Por confirmar')
        ->assertJsonPath('data.communications.0.status', 'suppressed')->assertJsonPath('data.communications.0.reason', 'Sin correo registrado')
        ->assertJsonPath('data.consents.current.operational_opt_in', true)->assertJsonPath('data.consents.current.marketing_opt_in', false);
    expect($respuesta->getContent())->not->toContain('Texto que no debe salir');
});

it('registra cada cambio de consentimiento con quién lo hizo', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $this->actingAs($clinica['recepcion']);
    $cliente = titularDe($this, $paciente);
    $version = $this->getJson("/api/v1/clients/{$cliente}")->json('data.lock_version');

    $this->putJson("/api/v1/clients/{$cliente}", ['marketing_opt_in' => true, 'lock_version' => $version])->assertOk();

    $cambios = $this->getJson("/api/v1/clients/{$cliente}/history")->assertOk()->assertJsonPath('data.consents.current.marketing_opt_in', true)->json('data.consents.changes');
    $ultimo = $cambios[0];
    expect($ultimo['by'])->not->toBeNull()
        ->and(collect($ultimo['changes'])->firstWhere('field', 'marketing_opt_in'))->toMatchArray(['label' => 'Promociones y novedades', 'from' => false, 'to' => true]);
    // El alta también queda: es el primer consentimiento que dio.
    expect(count($cambios))->toBeGreaterThanOrEqual(2);
});

it('quien puede ver clientes y pacientes, pero no la agenda, recibe las citas vacías', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $this->actingAs($clinica['recepcion']);
    $cliente = titularDe($this, $paciente);
    $laboratorio = personaConRol($clinica, 'laboratorio@alfa.test', 'lab_technician');
    $this->actingAs($laboratorio);

    expect($laboratorio->getAllPermissions()->pluck('name')->all())->toContain('clients.client.view', 'patients.patient.view')->not->toContain('scheduling.appointment.view');
    $this->getJson("/api/v1/clients/{$cliente}/history")->assertOk()->assertJsonPath('data.appointments', null)->assertJsonPath('data.pets.0.name', 'Max');
});

it('no entrega el historial de un cliente de otra clínica y deja constancia de la consulta', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $this->actingAs($clinica['recepcion']);
    $cliente = titularDe($this, $paciente);

    $this->getJson("/api/v1/clients/{$cliente}/history")->assertOk();
    expect(DB::table('access_logs')->where('resource_type', 'client')->where('resource_id', $cliente)->where('reason', 'history')->count())->toBe(1);
    $this->getJson('/api/v1/clients/'.str_repeat('0', 26).'/history')->assertNotFound();
});
