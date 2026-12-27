<?php

use App\Core\Tasks\Task;
use App\Modules\Scheduling\Models\Appointment;
use App\Modules\Scheduling\Models\WaitingListEntry;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

it('recurrencia: agenda la serie semanal y cada cita guarda su posición', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);

    $respuesta = $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['recurrence' => ['frequency' => 'weekly', 'count' => 3]]))->assertCreated()
        ->assertJsonPath('data.series.position', 1)->assertJsonPath('data.series.total', 3)
        ->assertJsonPath('meta.series.requested', 3)->assertJsonPath('meta.series.created', 3)->assertJsonPath('meta.series.skipped', []);

    $citas = Appointment::query()->withoutGlobalScopes()->where('series_id', $respuesta->json('data.series.id'))->orderBy('starts_at')->get();
    expect($citas)->toHaveCount(3)
        ->and($citas->pluck('series_position')->all())->toBe([1, 2, 3])
        ->and($citas->map(fn ($c) => $c->starts_at->setTimezone('America/Lima')->toDateString())->all())
        ->toBe([$agenda['date'], CarbonImmutable::parse($agenda['date'])->addWeek()->toDateString(), CarbonImmutable::parse($agenda['date'])->addWeeks(2)->toDateString()]);
});

it('recurrencia: una fecha que no se puede agendar se salta y se informa; las demás sí se crean', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);
    $otro = $this->postJson('/api/v1/patients', ['name' => 'Luna', 'species' => 'cat', 'owners' => [['client_id' => $this->getJson('/api/v1/clients')->json('data.0.id')]]])->assertCreated()->json('data.id');
    // Otro paciente ocupa el consultorio y al profesional la segunda semana.
    $segunda = CarbonImmutable::parse($agenda['date'])->addWeek()->toDateString();
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $otro, ['date' => $segunda]))->assertCreated();

    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['recurrence' => ['frequency' => 'weekly', 'count' => 3]]))->assertCreated()
        ->assertJsonPath('meta.series.created', 2)->assertJsonPath('meta.series.skipped.0.date', $segunda);

    expect(Appointment::query()->withoutGlobalScopes()->where('patient_id', $paciente)->count())->toBe(2);
});

it('recurrencia: si la primera cita no se puede agendar, no se crea ninguna', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);

    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['start_time' => '07:00', 'recurrence' => ['frequency' => 'weekly', 'count' => 3]]))->assertUnprocessable();

    expect(Appointment::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('recurrencia: valida la frecuencia y el máximo de citas', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);

    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['recurrence' => ['frequency' => 'daily', 'count' => 3]]))->assertUnprocessable()->assertJsonValidationErrors('recurrence.frequency');
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['recurrence' => ['frequency' => 'weekly', 'count' => 13]]))->assertUnprocessable()->assertJsonValidationErrors('recurrence.count');
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['recurrence' => ['frequency' => 'weekly', 'count' => 1]]))->assertUnprocessable()->assertJsonValidationErrors('recurrence.count');
});

it('lista de espera: recepción agrega, no se repite el mismo servicio y urgentes salen primero', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);
    $otro = $this->postJson('/api/v1/patients', ['name' => 'Luna', 'species' => 'cat', 'owners' => [['client_id' => $this->getJson('/api/v1/clients')->json('data.0.id')]]])->assertCreated()->json('data.id');

    $this->postJson('/api/v1/scheduling/waiting-list', ['patient_id' => $paciente, 'service_id' => $agenda['service'], 'preferred_from' => $agenda['date'], 'time_of_day' => 'morning'])->assertCreated()
        ->assertJsonPath('data.status', 'waiting')->assertJsonPath('data.patient.name', 'Max')->assertJsonPath('data.client.name', 'José Pérez Quispe')->assertJsonPath('data.time_of_day', 'morning');
    $this->postJson('/api/v1/scheduling/waiting-list', ['patient_id' => $paciente, 'service_id' => $agenda['service'], 'preferred_from' => $agenda['date']])->assertStatus(409)->assertJsonPath('code', 'already_waiting');
    $this->postJson('/api/v1/scheduling/waiting-list', ['patient_id' => $otro, 'service_id' => $agenda['service'], 'preferred_from' => $agenda['date'], 'priority' => 'urgent'])->assertCreated();

    $this->getJson('/api/v1/scheduling/waiting-list')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.patient.name', 'Luna')->assertJsonPath('data.0.priority', 'urgent');
});

it('lista de espera: rango de fechas inválido, paciente fallecido y permisos', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);

    $this->postJson('/api/v1/scheduling/waiting-list', ['patient_id' => $paciente, 'service_id' => $agenda['service'], 'preferred_from' => $agenda['date'], 'preferred_to' => '2000-01-01'])
        ->assertUnprocessable()->assertJsonValidationErrors('preferred_to');

    // Quien solo consulta puede ver la lista, no agregar.
    $this->actingAs($clinica['tecnico']);
    $this->getJson('/api/v1/scheduling/waiting-list')->assertOk();
    $this->postJson('/api/v1/scheduling/waiting-list', ['patient_id' => $paciente, 'service_id' => $agenda['service'], 'preferred_from' => $agenda['date']])->assertForbidden();
});

it('lista de espera: agendar convierte la solicitud en cita; si la cita falla, sigue esperando', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);
    $entrada = $this->postJson('/api/v1/scheduling/waiting-list', ['patient_id' => $paciente, 'service_id' => $agenda['service'], 'preferred_from' => $agenda['date']])->assertCreated()->json('data');

    // Fuera de horario: la cita falla y la solicitud no cambia.
    $this->postJson("/api/v1/scheduling/waiting-list/{$entrada['id']}/book", ['date' => $agenda['date'], 'start_time' => '07:00', 'lock_version' => $entrada['lock_version']])->assertUnprocessable();
    expect(WaitingListEntry::query()->withoutGlobalScopes()->firstOrFail()->status->value)->toBe('waiting')
        ->and(Appointment::query()->withoutGlobalScopes()->count())->toBe(0);

    $cita = $this->postJson("/api/v1/scheduling/waiting-list/{$entrada['id']}/book", ['date' => $agenda['date'], 'start_time' => '10:00', 'resource_id' => $agenda['resource'], 'staff_id' => $agenda['staff'], 'lock_version' => $entrada['lock_version']])
        ->assertCreated()->assertJsonPath('data.date', $agenda['date'])->assertJsonPath('data.start_time', '10:00');

    $guardada = WaitingListEntry::query()->withoutGlobalScopes()->firstOrFail();
    expect($guardada->status->value)->toBe('booked')->and($guardada->appointment_id)->toBe($cita->json('data.id'));
    $this->getJson('/api/v1/scheduling/waiting-list')->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/scheduling/waiting-list?status=booked')->assertJsonCount(1, 'data');
    // Ya agendada: no se puede agendar de nuevo.
    $this->postJson("/api/v1/scheduling/waiting-list/{$entrada['id']}/book", ['date' => $agenda['date'], 'start_time' => '12:00', 'lock_version' => 1])->assertStatus(409);
});

it('lista de espera: se retira con una nota y una versión vieja se rechaza', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);
    $entrada = $this->postJson('/api/v1/scheduling/waiting-list', ['patient_id' => $paciente, 'service_id' => $agenda['service'], 'preferred_from' => $agenda['date']])->assertCreated()->json('data');

    $this->postJson("/api/v1/scheduling/waiting-list/{$entrada['id']}/cancel", ['lock_version' => 99])->assertStatus(409);
    $this->postJson("/api/v1/scheduling/waiting-list/{$entrada['id']}/cancel", ['note' => 'El tutor ya consiguió cita', 'lock_version' => $entrada['lock_version']])->assertOk()
        ->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.status_reason', 'El tutor ya consiguió cita');
    $this->postJson("/api/v1/scheduling/waiting-list/{$entrada['id']}/cancel", ['lock_version' => 1])->assertStatus(409);
});

it('al cancelar una cita futura con gente en lista de espera se abre una tarea para recepción, sin repetirse', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);
    $otro = $this->postJson('/api/v1/patients', ['name' => 'Luna', 'species' => 'cat', 'owners' => [['client_id' => $this->getJson('/api/v1/clients')->json('data.0.id')]]])->assertCreated()->json('data.id');
    $this->postJson('/api/v1/scheduling/waiting-list', ['patient_id' => $otro, 'service_id' => $agenda['service'], 'preferred_from' => $agenda['date']])->assertCreated();
    $cita = $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente))->assertCreated()->json('data');

    $this->postJson("/api/v1/scheduling/appointments/{$cita['id']}/transition", ['to' => 'cancelled', 'reason_code' => 'client_request', 'lock_version' => $cita['lock_version']])->assertOk();

    $tareas = Task::query()->withoutGlobalScopes()->where('type', 'scheduling.waitlist')->get();
    expect($tareas)->toHaveCount(1)->and($tareas->first()->title)->toContain('Consulta general')->toContain('1 persona');
});

it('cancelar una cita sin nadie en lista de espera no abre tareas', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);
    $cita = $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente))->assertCreated()->json('data');

    $this->postJson("/api/v1/scheduling/appointments/{$cita['id']}/transition", ['to' => 'cancelled', 'reason_code' => 'client_request', 'lock_version' => $cita['lock_version']])->assertOk();

    expect(Task::query()->withoutGlobalScopes()->where('type', 'scheduling.waitlist')->count())->toBe(0);
});
