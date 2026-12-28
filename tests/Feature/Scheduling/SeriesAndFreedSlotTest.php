<?php

use App\Core\Tasks\Task;
use App\Modules\Scheduling\Models\Appointment;
use App\Modules\Scheduling\Models\WaitingListEntry;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

/** Agenda una serie semanal de $count citas y devuelve sus datos ordenados por fecha. */
function serieDe($test, array $agenda, string $paciente, int $count = 3): array
{
    $test->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['recurrence' => ['frequency' => 'weekly', 'count' => $count]]))->assertCreated();

    return Appointment::query()->withoutGlobalScopes()->where('patient_id', $paciente)->orderBy('starts_at')->get()->all();
}

function localDate(Appointment $cita): string
{
    return $cita->starts_at->setTimezone('America/Lima')->toDateString();
}

it('serie: cancelar esta y las siguientes deja intacta la anterior', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);
    [$primera, $segunda, $tercera] = serieDe($this, $agenda, $paciente);

    $this->postJson("/api/v1/scheduling/appointments/{$segunda->id}/series/cancel", ['reason_code' => 'client_request', 'lock_version' => $segunda->lock_version])
        ->assertOk()->assertJsonPath('data.changed', 2)->assertJsonPath('data.untouched', 0);

    expect($primera->fresh()->status->value)->not->toBe('cancelled')
        ->and($segunda->fresh()->status->value)->toBe('cancelled')
        ->and($tercera->fresh()->status->value)->toBe('cancelled');
});

it('serie: lo que ya no se puede cancelar se cuenta como intacto', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);
    [$primera, $segunda, $tercera] = serieDe($this, $agenda, $paciente);
    $tercera->status = 'cancelled';
    $tercera->save();

    $this->postJson("/api/v1/scheduling/appointments/{$primera->id}/series/cancel", ['reason_code' => 'client_request', 'lock_version' => $primera->lock_version])
        ->assertOk()->assertJsonPath('data.changed', 2)->assertJsonPath('data.untouched', 1);
});

it('serie: una cita suelta no es una serie y una versión vieja se rechaza', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);
    $suelta = $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente))->assertCreated()->json('data');

    $this->postJson("/api/v1/scheduling/appointments/{$suelta['id']}/series/cancel", ['reason_code' => 'client_request', 'lock_version' => $suelta['lock_version']])
        ->assertStatus(409)->assertJsonPath('code', 'not_in_series');

    $otraFecha = ['date' => CarbonImmutable::parse($agenda['date'])->addDays(3)->toDateString(), 'start_time' => '14:00'];
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, [...$otraFecha, 'recurrence' => ['frequency' => 'weekly', 'count' => 2]]))->assertCreated();
    $primera = Appointment::query()->withoutGlobalScopes()->whereNotNull('series_id')->firstOrFail();
    $this->postJson("/api/v1/scheduling/appointments/{$primera->id}/series/cancel", ['reason_code' => 'client_request', 'lock_version' => 99])->assertStatus(409);
});

it('serie: mover esta y las siguientes conserva la serie y desplaza las fechas', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);
    [$primera, $segunda, $tercera] = serieDe($this, $agenda, $paciente);
    $destino = CarbonImmutable::parse(localDate($segunda))->addDays(2)->toDateString();

    $this->postJson("/api/v1/scheduling/appointments/{$segunda->id}/series/reschedule", ['date' => $destino, 'start_time' => '11:00', 'reason_code' => 'client_request', 'lock_version' => $segunda->lock_version])
        ->assertOk()->assertJsonPath('data.changed', 2);

    $vigentes = Appointment::query()->withoutGlobalScopes()->where('series_id', $primera->series_id)->where('status', '!=', 'rescheduled')->orderBy('starts_at')->get();
    expect($vigentes)->toHaveCount(3)
        ->and(localDate($vigentes[1]))->toBe($destino)
        ->and(localDate($vigentes[2]))->toBe(CarbonImmutable::parse(localDate($tercera))->addDays(2)->toDateString())
        ->and($vigentes->pluck('series_total')->unique()->all())->toBe([3]);
});

it('serie: si una cita no se puede mover no se cambia ninguna', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);
    [$primera, $segunda] = serieDe($this, $agenda, $paciente);

    // 07:00 queda fuera del horario de la sede: la primera cita a mover falla y nada cambia.
    $this->postJson("/api/v1/scheduling/appointments/{$segunda->id}/series/reschedule", ['date' => localDate($segunda), 'start_time' => '07:00', 'reason_code' => 'client_request', 'lock_version' => $segunda->lock_version])
        ->assertStatus(409)->assertJsonPath('code', 'series_conflict');

    expect(Appointment::query()->withoutGlobalScopes()->where('series_id', $primera->series_id)->where('status', 'rescheduled')->count())->toBe(0)
        ->and(Appointment::query()->withoutGlobalScopes()->where('series_id', $primera->series_id)->count())->toBe(3);
});

it('serie: quien solo consulta no puede cambiarla', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);
    [$primera] = serieDe($this, $agenda, $paciente);

    $this->actingAs($clinica['tecnico']);
    $this->postJson("/api/v1/scheduling/appointments/{$primera->id}/series/cancel", ['reason_code' => 'client_request', 'lock_version' => $primera->lock_version])->assertForbidden();
});

it('horario liberado: solo una cita cancelada lo ofrece y lista a quienes coinciden', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);
    $otro = $this->postJson('/api/v1/patients', ['name' => 'Luna', 'species' => 'cat', 'owners' => [['client_id' => $this->getJson('/api/v1/clients')->json('data.0.id')]]])->assertCreated()->json('data.id');
    $this->postJson('/api/v1/scheduling/waiting-list', ['patient_id' => $otro, 'service_id' => $agenda['service'], 'preferred_from' => $agenda['date'], 'priority' => 'urgent'])->assertCreated();
    $cita = $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente))->assertCreated()->json('data');

    $this->getJson("/api/v1/scheduling/appointments/{$cita['id']}/freed-slot")->assertStatus(409)->assertJsonPath('code', 'invalid_state');

    $this->postJson("/api/v1/scheduling/appointments/{$cita['id']}/transition", ['to' => 'cancelled', 'reason_code' => 'client_request', 'lock_version' => $cita['lock_version']])->assertOk();

    $this->getJson("/api/v1/scheduling/appointments/{$cita['id']}/freed-slot")->assertOk()
        ->assertJsonPath('data.slot.appointment_id', $cita['id'])->assertJsonPath('data.slot.date', $agenda['date'])->assertJsonPath('data.slot.free', true)
        ->assertJsonCount(1, 'data.entries')->assertJsonPath('data.entries.0.patient.name', 'Luna');
});

it('horario liberado: se ofrece solo a quien coincide en servicio y momento del día', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);
    $otro = $this->postJson('/api/v1/patients', ['name' => 'Luna', 'species' => 'cat', 'owners' => [['client_id' => $this->getJson('/api/v1/clients')->json('data.0.id')]]])->assertCreated()->json('data.id');
    // La cita liberada es a las 10:00 (mañana): quien quiere tarde no coincide.
    $this->postJson('/api/v1/scheduling/waiting-list', ['patient_id' => $otro, 'service_id' => $agenda['service'], 'preferred_from' => $agenda['date'], 'time_of_day' => 'afternoon'])->assertCreated();
    $cita = $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['start_time' => '10:00']))->assertCreated()->json('data');
    $this->postJson("/api/v1/scheduling/appointments/{$cita['id']}/transition", ['to' => 'cancelled', 'reason_code' => 'client_request', 'lock_version' => $cita['lock_version']])->assertOk();

    $this->getJson("/api/v1/scheduling/appointments/{$cita['id']}/freed-slot")->assertOk()->assertJsonCount(0, 'data.entries');
});

it('horario liberado: agendar desde la tarea la resuelve', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);
    $otro = $this->postJson('/api/v1/patients', ['name' => 'Luna', 'species' => 'cat', 'owners' => [['client_id' => $this->getJson('/api/v1/clients')->json('data.0.id')]]])->assertCreated()->json('data.id');
    $entrada = $this->postJson('/api/v1/scheduling/waiting-list', ['patient_id' => $otro, 'service_id' => $agenda['service'], 'preferred_from' => $agenda['date']])->assertCreated()->json('data');
    $cita = $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente))->assertCreated()->json('data');
    $this->postJson("/api/v1/scheduling/appointments/{$cita['id']}/transition", ['to' => 'cancelled', 'reason_code' => 'client_request', 'lock_version' => $cita['lock_version']])->assertOk();

    $tarea = Task::query()->withoutGlobalScopes()->where('type', 'scheduling.waitlist')->firstOrFail();
    expect($tarea->subject_id)->toBe($cita['id'])->and($tarea->status->value)->not->toBe('done');

    $this->postJson("/api/v1/scheduling/waiting-list/{$entrada['id']}/book", [
        'date' => $agenda['date'], 'start_time' => $cita['start_time'], 'resource_id' => $agenda['resource'], 'staff_id' => $agenda['staff'],
        'lock_version' => $entrada['lock_version'], 'freed_from' => $cita['id'],
    ])->assertCreated();

    expect(WaitingListEntry::query()->withoutGlobalScopes()->firstOrFail()->status->value)->toBe('booked')
        ->and($tarea->fresh()->status->value)->toBe('done');
});

it('horario liberado: una cita ajena a la clínica no existe', function (): void {
    [$clinica] = clinicaConPaciente($this);
    $this->actingAs($clinica['recepcion']);

    $this->getJson('/api/v1/scheduling/appointments/'.str_repeat('0', 26).'/freed-slot')->assertNotFound();
});
