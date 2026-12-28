<?php

use App\Core\Tenancy\TenantContext;
use App\Modules\Organization\Domain\PeruHolidays;
use App\Modules\Organization\Models\Branch;
use App\Modules\Patients\Application\Events\PatientDeceased;
use App\Modules\Scheduling\Models\Appointment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

it('recepción agenda una cita: toma el titular, calcula el fin en hora local y queda por confirmar', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);

    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente))->assertCreated()
        ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.status_label', 'Por confirmar')
        ->assertJsonPath('data.start_time', '09:00')->assertJsonPath('data.end_time', '09:30')->assertJsonPath('data.date', $agenda['date'])
        ->assertJsonPath('data.patient.name', 'Max')->assertJsonPath('data.client.name', 'José Pérez Quispe')
        ->assertJsonPath('data.service.name', 'Consulta general')->assertJsonPath('data.staff.name', 'Dra. Rosa Vega')->assertJsonPath('data.resource.name', 'Consultorio 1');

    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['start_time' => '11:00', 'confirm' => true]))->assertCreated()
        ->assertJsonPath('data.status', 'confirmed');
    expect(Appointment::query()->withoutGlobalScopes()->pluck('code')->sort()->values()->all())->toBe([sprintf('CIT-%d-000001', now()->year), sprintf('CIT-%d-000002', now()->year)]);
});

it('no permite el mismo consultorio, el mismo profesional ni el mismo paciente a la misma hora; respeta el tiempo de preparación', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);
    $otro = $this->postJson('/api/v1/patients', ['name' => 'Luna', 'species' => 'cat', 'owners' => [['client_id' => $this->getJson('/api/v1/clients')->json('data.0.id')]]])->assertCreated()->json('data.id');
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente))->assertCreated();

    // Mismo consultorio con otro profesional y otro paciente.
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $otro, ['staff_id' => null, 'start_time' => '09:15']))->assertStatus(409)
        ->assertJsonPath('code', 'appointment_conflict')->assertJsonPath('conflicts.0.kind', 'resource');
    // Mismo profesional en otro consultorio: no hay otro consultorio, así que va sin recurso.
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $otro, ['resource_id' => null, 'start_time' => '09:15']))->assertStatus(409)
        ->assertJsonPath('conflicts.0.kind', 'staff');
    // El mismo paciente no puede estar en dos citas a la vez.
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['resource_id' => null, 'staff_id' => null, 'start_time' => '09:10']))->assertStatus(409)
        ->assertJsonPath('conflicts.0.kind', 'patient');
    // La consulta dura 30 min y deja 5 de preparación: a las 09:30 el consultorio aún se está limpiando.
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $otro, ['staff_id' => null, 'start_time' => '09:30']))->assertStatus(409);
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $otro, ['staff_id' => null, 'start_time' => '09:45']))->assertCreated();
});

it('rechaza horas fuera del horario de la sede, feriados, el pasado y servicios que piden otro recurso', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);

    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['start_time' => '08:30']))->assertUnprocessable()->assertJsonValidationErrors('start_time');
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['start_time' => '17:45']))->assertUnprocessable()->assertJsonValidationErrors('start_time');
    $feriado = CarbonImmutable::now('America/Lima')->addYear()->month(7)->day(28)->toDateString();
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['date' => $feriado]))->assertUnprocessable()->assertJsonValidationErrors('date');
    // Un día hábil pasado (sin feriado ni domingo), para que el rechazo sea por la hora y no por el calendario.
    $pasado = CarbonImmutable::now('America/Lima')->subDays(3);
    while ($pasado->isSunday() || PeruHolidays::nameOf($pasado) !== null) {
        $pasado = $pasado->subDay();
    }
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['date' => $pasado->toDateString()]))->assertUnprocessable()->assertJsonValidationErrors('start_time');

    $cirugia = collect($this->getJson('/api/v1/scheduling/services')->json('data'))->firstWhere('name', 'Cirugía');
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['service_id' => $cirugia['id']]))->assertUnprocessable()->assertJsonValidationErrors('resource_id');
});

it('no agenda a un paciente fallecido ni inactivo', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);

    DB::table('patients')->where('id', $paciente)->update(['status' => 'inactive']);
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente))->assertStatus(409)->assertJsonPath('code', 'patient_inactive');
    DB::table('patients')->where('id', $paciente)->update(['status' => 'deceased', 'deceased_at' => now()->utc()]);
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente))->assertStatus(409)->assertJsonPath('code', 'patient_deceased');
});

it('las citas siguen sus estados: confirmar, esperar, y cancelar o marcar inasistencia con su motivo', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);
    $cita = $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente))->assertCreated()->json('data');
    $url = "/api/v1/scheduling/appointments/{$cita['id']}/transition";

    // Saltarse un paso no se puede: por confirmar → en atención.
    $this->postJson($url, ['to' => 'in_service', 'lock_version' => $cita['lock_version']])->assertStatus(409)->assertJsonPath('code', 'invalid_transition');
    $confirmada = $this->postJson($url, ['to' => 'confirmed', 'lock_version' => $cita['lock_version']])->assertOk()->assertJsonPath('data.status', 'confirmed')->json('data');
    // Otra persona la cambió antes: se avisa y no se pisa.
    $this->postJson($url, ['to' => 'waiting', 'lock_version' => $cita['lock_version']])->assertStatus(409)->assertJsonPath('code', 'stale_record');
    // Cancelar exige un motivo de la lista; «otro» exige el detalle.
    $this->postJson($url, ['to' => 'cancelled', 'lock_version' => $confirmada['lock_version']])->assertUnprocessable()->assertJsonValidationErrors('reason_code');
    $this->postJson($url, ['to' => 'cancelled', 'reason_code' => 'other', 'lock_version' => $confirmada['lock_version']])->assertUnprocessable()->assertJsonValidationErrors('reason_note');
    $this->postJson($url, ['to' => 'cancelled', 'reason_code' => 'client_request', 'lock_version' => $confirmada['lock_version']])->assertOk()
        ->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.status_reason', 'A pedido del tutor')->assertJsonPath('data.allowed_next', []);

    // La inasistencia usa sus propios motivos.
    $otra = $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['confirm' => true]))->assertCreated()->json('data');
    $this->postJson("/api/v1/scheduling/appointments/{$otra['id']}/transition", ['to' => 'no_show', 'reason_code' => 'client_request', 'lock_version' => $otra['lock_version']])->assertUnprocessable();
    $this->postJson("/api/v1/scheduling/appointments/{$otra['id']}/transition", ['to' => 'no_show', 'reason_code' => 'no_notice', 'lock_version' => $otra['lock_version']])->assertOk()
        ->assertJsonPath('data.status', 'no_show');
    // Una cita cancelada libera el consultorio.
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente))->assertCreated();
});

it('reprogramar crea la cita nueva, deja la anterior como «Reprogramada» y no choca consigo misma', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);
    $cita = $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['confirm' => true]))->assertCreated()->json('data');
    $url = "/api/v1/scheduling/appointments/{$cita['id']}/reschedule";

    $this->postJson($url, ['date' => $agenda['date'], 'start_time' => '09:15', 'lock_version' => $cita['lock_version']])->assertUnprocessable()->assertJsonValidationErrors('reason_code');
    $nueva = $this->postJson($url, ['date' => $agenda['date'], 'start_time' => '09:15', 'reason_code' => 'client_request', 'lock_version' => $cita['lock_version']])->assertCreated()
        ->assertJsonPath('data.start_time', '09:15')->assertJsonPath('data.status', 'confirmed')->assertJsonPath('data.rescheduled_from_id', $cita['id'])->json('data');
    $this->getJson("/api/v1/scheduling/appointments/{$cita['id']}")->assertOk()->assertJsonPath('data.status', 'rescheduled')->assertJsonPath('data.status_reason', 'A pedido del tutor');

    // Si el nuevo horario está ocupado, la anterior se queda como estaba.
    $bloqueo = $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['start_time' => '14:00', 'resource_id' => null, 'staff_id' => null]))->assertCreated()->json('data');
    $this->postJson("/api/v1/scheduling/appointments/{$nueva['id']}/reschedule", ['date' => $agenda['date'], 'start_time' => '14:10', 'reason_code' => 'clinic_rescheduled', 'lock_version' => $nueva['lock_version']])->assertStatus(409);
    $this->getJson("/api/v1/scheduling/appointments/{$nueva['id']}")->assertJsonPath('data.status', 'confirmed');
    expect($bloqueo['status'])->toBe('pending');
});

it('las horas libres excluyen lo ocupado y lo que no cabe antes del cierre', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente))->assertCreated();

    $consulta = fn (array $extra = []): array => $this->getJson('/api/v1/scheduling/availability?'.http_build_query(['date' => $agenda['date'], 'service_id' => $agenda['service'], ...$extra]))->assertOk()->json('data');
    $libre = collect($consulta()['slots'])->pluck('start');
    expect($libre->first())->toBe('09:00')->and($libre->last())->toBe('17:30');

    $ocupado = collect($consulta(['resource_id' => $agenda['resource']])['slots'])->pluck('start');
    expect($ocupado->first())->toBe('09:45')->and($ocupado)->not->toContain('09:15')->not->toContain('09:30');
});

it('cuando un paciente fallece se cancelan sus citas futuras con el motivo (C13)', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);
    $futura = $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['confirm' => true]))->assertCreated()->json('data.id');

    event(new PatientDeceased($clinica['organization']->id, $paciente, CarbonImmutable::now()));

    $this->getJson("/api/v1/scheduling/appointments/{$futura}")->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.status_reason', 'Fallecimiento del paciente');
});

it('quien solo consulta ve la agenda pero no agenda; los servicios los administran administración y dirección médica', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['tecnico']);
    $this->getJson('/api/v1/scheduling/services')->assertOk();
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente))->assertForbidden();

    $this->actingAs($clinica['recepcion']);
    $this->postJson('/api/v1/scheduling/services', ['name' => 'Rayos X', 'duration_minutes' => 20])->assertForbidden();

    $this->actingAs($clinica['admin']);
    $servicio = $this->postJson('/api/v1/scheduling/services', ['name' => 'Rayos X', 'duration_minutes' => 20, 'buffer_minutes' => 10, 'resource_type' => 'procedure_room'])->assertCreated()
        ->assertJsonPath('data.resource_type_label', 'Sala de procedimientos')->json('data');
    $this->postJson('/api/v1/scheduling/services', ['name' => 'rayos x', 'duration_minutes' => 20])->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->putJson("/api/v1/scheduling/services/{$servicio['id']}", ['name' => 'Rayos X', 'duration_minutes' => 25, 'is_active' => false, 'lock_version' => $servicio['lock_version']])->assertOk()->assertJsonPath('data.is_active', false);

    // Un servicio desactivado no se ofrece a quien agenda.
    $this->actingAs($clinica['recepcion']);
    expect(collect($this->getJson('/api/v1/scheduling/services')->json('data'))->pluck('name'))->not->toContain('Rayos X');
});

it('un usuario no ve las citas de otra sede', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);
    $cita = $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente))->assertCreated()->json('data.id');

    $otraSede = app(TenantContext::class)->runAs($clinica['organization']->id, fn () => Branch::query()->create(['name' => 'Sede norte', 'code' => 'NORTE']));
    $clinica['recepcion']->branchScopes()->sync([$otraSede->id => ['organization_id' => $clinica['organization']->id]]);
    $this->actingAs($clinica['recepcion']->refresh());

    $this->getJson("/api/v1/scheduling/appointments/{$cita}")->assertNotFound();
    $this->getJson('/api/v1/scheduling/appointments?from='.$agenda['date'].'&to='.$agenda['date'])->assertOk()->assertJsonCount(0, 'data');
});

it('los formularios piden los motivos de cancelación e inasistencia, solo de esas categorías', function (): void {
    [$clinica] = clinicaConPaciente($this);
    $this->actingAs($clinica['recepcion']);

    $this->getJson('/api/v1/reasons?category=appointment_cancellation')->assertOk()->assertJsonPath('data.0.code', 'client_request')->assertJsonPath('data.0.label', 'A pedido del tutor');
    expect(collect($this->getJson('/api/v1/reasons?category=appointment_no_show')->assertOk()->json('data'))->pluck('code')->all())->toContain('no_notice');
    $this->getJson('/api/v1/reasons?category=clinical_override')->assertUnprocessable();
}
);
