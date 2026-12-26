<?php

use App\Core\Tenancy\TenantContext;
use App\Modules\Scheduling\Models\Appointment;
use App\Modules\Staff\Models\Staff;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

/** @return list<array{weekday: int, opens_at: string, closes_at: string}> todos los días de 10:00 a 14:00 */
function horarioDeLaManana(): array
{
    return array_map(fn (int $dia): array => ['weekday' => $dia, 'opens_at' => '10:00', 'closes_at' => '14:00'], range(1, 7));
}

/**
 * @param  array<string, mixed>  $agenda
 * @return list<string>
 */
function horasLibres(mixed $test, array $agenda, string $staff): array
{
    return collect($test->getJson('/api/v1/scheduling/availability?'.http_build_query(['date' => $agenda['date'], 'service_id' => $agenda['service'], 'staff_id' => $staff]))->assertOk()->json('data.slots'))->pluck('start')->all();
}

it('administración define el horario semanal por sede; recepción no lo ve ni lo cambia', function (): void {
    [$clinica] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['admin']);

    $this->putJson("/api/v1/staff/{$agenda['staff']}/schedule/{$agenda['branch']}", ['ranges' => horarioDeLaManana()])->assertOk()
        ->assertJsonPath('data.branches.0.branch_id', $agenda['branch'])->assertJsonCount(7, 'data.branches.0.ranges')->assertJsonPath('data.branches.0.ranges.0.opens_at', '10:00');
    $this->putJson("/api/v1/staff/{$agenda['staff']}/schedule/{$agenda['branch']}", ['ranges' => [['weekday' => 1, 'opens_at' => '10:00', 'closes_at' => '10:00']]])->assertUnprocessable()->assertJsonValidationErrors('ranges.0.closes_at');
    $this->putJson("/api/v1/staff/{$agenda['staff']}/schedule/{$agenda['branch']}", ['ranges' => [['weekday' => 1, 'opens_at' => '09:00', 'closes_at' => '12:00'], ['weekday' => 1, 'opens_at' => '11:00', 'closes_at' => '13:00']]])->assertUnprocessable()->assertJsonValidationErrors('ranges.1.opens_at');

    $this->actingAs($clinica['recepcion']);
    $this->getJson("/api/v1/staff/{$agenda['staff']}/schedule")->assertForbidden();
    $this->putJson("/api/v1/staff/{$agenda['staff']}/schedule/{$agenda['branch']}", ['ranges' => []])->assertForbidden();
});

it('con horario propio solo se ofrecen y se aceptan horas dentro de su jornada; sin horario rige el de la sede', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);

    expect(horasLibres($this, $agenda, $agenda['staff']))->toContain('09:00')->toContain('17:30');

    $this->actingAs($clinica['admin']);
    $this->putJson("/api/v1/staff/{$agenda['staff']}/schedule/{$agenda['branch']}", ['ranges' => horarioDeLaManana()])->assertOk();

    $this->actingAs($clinica['recepcion']);
    $horas = horasLibres($this, $agenda, $agenda['staff']);
    expect($horas)->toContain('10:00')->toContain('13:30')->not->toContain('09:45')->not->toContain('13:45');

    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['start_time' => '09:00']))->assertUnprocessable()->assertJsonValidationErrors('staff_id')
        ->assertJsonPath('errors.staff_id.0', 'El profesional no trabaja en ese horario.');
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['start_time' => '10:00']))->assertCreated();
    // Sin profesional elegido, la sede sigue rigiendo.
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['staff_id' => null, 'resource_id' => null, 'start_time' => '16:00']))->assertCreated();
});

it('una ausencia bloquea la agenda de esa persona; con horas bloquea solo ese tramo; cancelarla la libera', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['admin']);

    $vacaciones = $this->postJson("/api/v1/staff/{$agenda['staff']}/absences", ['kind' => 'vacation', 'starts_on' => $agenda['date'], 'ends_on' => $agenda['date']])->assertCreated()
        ->assertJsonPath('data.kind_label', 'Vacaciones')->json('data');

    $this->actingAs($clinica['recepcion']);
    expect(horasLibres($this, $agenda, $agenda['staff']))->toBe([]);
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente))->assertUnprocessable()->assertJsonPath('errors.staff_id.0', 'El profesional está ausente (vacaciones).');

    $this->actingAs($clinica['admin']);
    $this->postJson("/api/v1/staff/{$agenda['staff']}/absences/{$vacaciones['id']}/cancel", ['reason' => 'Se canceló el viaje'])->assertOk()->assertJsonPath('data.status', 'cancelled');
    $this->postJson("/api/v1/staff/{$agenda['staff']}/absences/{$vacaciones['id']}/cancel")->assertStatus(409);
    $this->postJson("/api/v1/staff/{$agenda['staff']}/absences", ['kind' => 'permission', 'starts_on' => $agenda['date'], 'ends_on' => $agenda['date'], 'starts_time' => '10:00', 'ends_time' => '12:00'])->assertCreated();

    $this->actingAs($clinica['recepcion']);
    $horas = horasLibres($this, $agenda, $agenda['staff']);
    expect($horas)->toContain('09:00')->toContain('09:30')->not->toContain('10:00')->not->toContain('11:30')->toContain('12:00')->not->toContain('09:45');
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['start_time' => '12:00']))->assertCreated();
});

it('valida las ausencias: fechas, permisos por horas de un solo día y tipo conocido', function (): void {
    [$clinica] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['admin']);
    $url = "/api/v1/staff/{$agenda['staff']}/absences";

    $this->postJson($url, ['kind' => 'vacation', 'starts_on' => '2027-03-10', 'ends_on' => '2027-03-01'])->assertUnprocessable()->assertJsonValidationErrors('ends_on');
    $this->postJson($url, ['kind' => 'permission', 'starts_on' => '2027-03-10', 'ends_on' => '2027-03-11', 'starts_time' => '10:00', 'ends_time' => '12:00'])->assertUnprocessable()->assertJsonValidationErrors('ends_on');
    $this->postJson($url, ['kind' => 'permission', 'starts_on' => '2027-03-10', 'ends_on' => '2027-03-10', 'starts_time' => '12:00', 'ends_time' => '10:00'])->assertUnprocessable()->assertJsonValidationErrors('ends_time');
    $this->postJson($url, ['kind' => 'siesta', 'starts_on' => '2027-03-10', 'ends_on' => '2027-03-10'])->assertUnprocessable()->assertJsonValidationErrors('kind');
});

it('una ausencia no cancela citas: abre una tarea en la bandeja para reasignarlas', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);
    $cita = $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['confirm' => true]))->assertCreated()->json('data.id');

    $this->actingAs($clinica['admin']);
    $this->postJson("/api/v1/staff/{$agenda['staff']}/absences", ['kind' => 'sick', 'starts_on' => $agenda['date'], 'ends_on' => $agenda['date']])->assertCreated();

    expect(collect($this->getJson('/api/v1/inbox/tasks?status=pending')->assertOk()->json('data'))->pluck('title')->all())->toContain('Reasignar 1 cita de Dra. Rosa Vega');
    $this->getJson("/api/v1/scheduling/appointments/{$cita}")->assertOk()->assertJsonPath('data.status', 'confirmed');
    // Una ausencia en otro período no avisa de nada.
    $this->postJson("/api/v1/staff/{$agenda['staff']}/absences", ['kind' => 'vacation', 'starts_on' => CarbonImmutable::parse($agenda['date'])->addDays(40)->toDateString(), 'ends_on' => CarbonImmutable::parse($agenda['date'])->addDays(45)->toDateString()])->assertCreated();
    expect(collect($this->getJson('/api/v1/inbox/tasks?status=pending')->json('data'))->where('type', 'scheduling.reassign'))->toHaveCount(1);
});

it('una guardia suma horas fuera del horario semanal solo ese día', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['admin']);
    $this->putJson("/api/v1/staff/{$agenda['staff']}/schedule/{$agenda['branch']}", ['ranges' => horarioDeLaManana()])->assertOk();
    $guardia = $this->postJson("/api/v1/staff/{$agenda['staff']}/on-call", ['branch_id' => $agenda['branch'], 'on_date' => $agenda['date'], 'starts_time' => '16:00', 'ends_time' => '18:00', 'note' => 'Guardia nocturna'])->assertCreated()->json('data');
    $this->postJson("/api/v1/staff/{$agenda['staff']}/on-call", ['branch_id' => $agenda['branch'], 'on_date' => $agenda['date'], 'starts_time' => '17:00', 'ends_time' => '18:00'])->assertUnprocessable()->assertJsonValidationErrors('starts_time');

    $this->actingAs($clinica['recepcion']);
    expect(horasLibres($this, $agenda, $agenda['staff']))->toContain('10:00')->toContain('16:00')->toContain('17:30')->not->toContain('14:00');
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['start_time' => '16:30']))->assertCreated();

    $this->actingAs($clinica['admin']);
    $this->postJson("/api/v1/staff/{$agenda['staff']}/on-call/{$guardia['id']}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    $this->actingAs($clinica['recepcion']);
    expect(horasLibres($this, $agenda, $agenda['staff']))->not->toContain('16:00');
});

it('no se cambia el horario de quien fue dado de baja', function (): void {
    [$clinica] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    app(TenantContext::class)->runAs($clinica['organization']->id, fn () => Staff::query()->whereKey($agenda['staff'])->update(['status' => 'offboarded']));
    $this->actingAs($clinica['admin']);

    $this->putJson("/api/v1/staff/{$agenda['staff']}/schedule/{$agenda['branch']}", ['ranges' => horarioDeLaManana()])->assertStatus(409)->assertJsonPath('code', 'staff_offboarded');
    $this->postJson("/api/v1/staff/{$agenda['staff']}/absences", ['kind' => 'vacation', 'starts_on' => $agenda['date'], 'ends_on' => $agenda['date']])->assertStatus(409);
    expect(Appointment::query()->withoutGlobalScopes()->count())->toBe(0);
});
