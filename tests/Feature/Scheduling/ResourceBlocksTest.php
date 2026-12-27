<?php

use App\Modules\Scheduling\Models\ResourceBlock;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

/** @param array<string, mixed> $agenda */
function bloqueoValido(array $agenda, array $override = []): array
{
    return ['resource_id' => $agenda['resource'], 'starts_on' => $agenda['date'], 'starts_time' => '09:00', 'ends_on' => $agenda['date'], 'ends_time' => '12:00', 'reason' => 'Mantenimiento del aire acondicionado', ...$override];
}

it('bloquear un recurso: queda con su motivo y el tramo en hora local', function (): void {
    [$clinica] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['admin']);

    $this->postJson('/api/v1/scheduling/resource-blocks', bloqueoValido($agenda))->assertCreated()
        ->assertJsonPath('data.resource.name', 'Consultorio 1')->assertJsonPath('data.starts_time', '09:00')->assertJsonPath('data.ends_time', '12:00')
        ->assertJsonPath('data.reason', 'Mantenimiento del aire acondicionado')->assertJsonPath('data.status', 'active');

    $this->getJson('/api/v1/scheduling/resource-blocks')->assertOk()->assertJsonCount(1, 'data');
});

it('un recurso bloqueado no ofrece esas horas y rechaza reservas con un motivo claro', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['admin']);
    $this->postJson('/api/v1/scheduling/resource-blocks', bloqueoValido($agenda))->assertCreated();

    $this->actingAs($clinica['recepcion']);
    $horas = collect($this->getJson("/api/v1/scheduling/availability?date={$agenda['date']}&service_id={$agenda['service']}&resource_id={$agenda['resource']}")->assertOk()->json('data.slots'))->pluck('start');
    expect($horas)->not->toContain('09:00')->not->toContain('11:30')->toContain('12:00');

    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['start_time' => '10:00']))->assertStatus(409)
        ->assertJsonPath('code', 'resource_blocked')->assertJsonFragment(['detail' => 'El consultorio o recurso está bloqueado en ese horario: Mantenimiento del aire acondicionado.']);
    // Otro horario del mismo día sí se puede.
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['start_time' => '13:00']))->assertCreated();
});

it('quitar el bloqueo devuelve las horas', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['admin']);
    $bloqueo = $this->postJson('/api/v1/scheduling/resource-blocks', bloqueoValido($agenda))->assertCreated()->json('data');

    $this->postJson("/api/v1/scheduling/resource-blocks/{$bloqueo['id']}/remove", ['lock_version' => $bloqueo['lock_version']])->assertOk()->assertJsonPath('data.status', 'cancelled');
    $this->getJson('/api/v1/scheduling/resource-blocks')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/scheduling/resource-blocks?history=1')->assertOk()->assertJsonCount(1, 'data');

    $this->actingAs($clinica['recepcion']);
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['start_time' => '10:00']))->assertCreated();
});

it('quitar dos veces o con una versión vieja se rechaza', function (): void {
    [$clinica] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['admin']);
    $bloqueo = $this->postJson('/api/v1/scheduling/resource-blocks', bloqueoValido($agenda))->assertCreated()->json('data');
    $url = "/api/v1/scheduling/resource-blocks/{$bloqueo['id']}/remove";

    $this->postJson($url, ['lock_version' => 9])->assertStatus(409)->assertJsonPath('code', 'stale_record');
    $this->postJson($url, ['lock_version' => $bloqueo['lock_version']])->assertOk();
    $this->postJson($url, ['lock_version' => $bloqueo['lock_version'] + 1])->assertStatus(409)->assertJsonPath('code', 'invalid_state');
});

it('un bloqueo no cancela citas: abre una tarea para reubicarlas', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);
    $cita = $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['start_time' => '10:00', 'confirm' => true]))->assertCreated()->json('data.id');

    $this->actingAs($clinica['admin']);
    $this->postJson('/api/v1/scheduling/resource-blocks', bloqueoValido($agenda))->assertCreated();

    expect(collect($this->getJson('/api/v1/inbox/tasks?status=pending')->assertOk()->json('data'))->pluck('title')->all())->toContain('Reubicar 1 cita de Consultorio 1');
    $this->getJson("/api/v1/scheduling/appointments/{$cita}")->assertOk()->assertJsonPath('data.status', 'confirmed');
});

it('un bloqueo sin citas en ese tramo no abre tarea', function (): void {
    [$clinica] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['admin']);
    $this->postJson('/api/v1/scheduling/resource-blocks', bloqueoValido($agenda))->assertCreated();

    expect(collect($this->getJson('/api/v1/inbox/tasks?status=pending')->json('data'))->where('type', 'scheduling.reassign'))->toHaveCount(0);
});

it('valida el tramo: el fin después del inicio, que no sea del pasado y un máximo de 90 días', function (): void {
    [$clinica] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['admin']);
    $url = '/api/v1/scheduling/resource-blocks';

    $this->postJson($url, bloqueoValido($agenda, ['ends_time' => '08:00']))->assertUnprocessable()->assertJsonValidationErrors('ends_time');
    $this->postJson($url, bloqueoValido($agenda, ['starts_on' => '2020-01-01', 'ends_on' => '2020-01-02']))->assertUnprocessable()->assertJsonValidationErrors('ends_on');
    $this->postJson($url, bloqueoValido($agenda, ['ends_on' => CarbonImmutable::parse($agenda['date'])->addDays(120)->toDateString()]))->assertUnprocessable()->assertJsonValidationErrors('ends_on');
    $this->postJson($url, bloqueoValido($agenda, ['reason' => 'ab']))->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->postJson($url, bloqueoValido($agenda, ['resource_id' => str()->ulid()]))->assertUnprocessable()->assertJsonValidationErrors('resource_id');
    expect(ResourceBlock::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('solo quien administra crea o quita bloqueos; quien agenda solo los ve', function (): void {
    [$clinica] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['admin']);
    $bloqueo = $this->postJson('/api/v1/scheduling/resource-blocks', bloqueoValido($agenda))->assertCreated()->json('data');

    $this->actingAs($clinica['recepcion']);
    $this->getJson('/api/v1/scheduling/resource-blocks')->assertOk()->assertJsonCount(1, 'data');
    $this->postJson('/api/v1/scheduling/resource-blocks', bloqueoValido($agenda))->assertForbidden();
    $this->postJson("/api/v1/scheduling/resource-blocks/{$bloqueo['id']}/remove", ['lock_version' => 0])->assertForbidden();
});

it('la serie salta la fecha con el recurso bloqueado y avisa por qué', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $segunda = CarbonImmutable::parse($agenda['date'])->addWeek()->toDateString();
    $this->actingAs($clinica['admin']);
    $this->postJson('/api/v1/scheduling/resource-blocks', bloqueoValido($agenda, ['starts_on' => $segunda, 'ends_on' => $segunda, 'starts_time' => '08:00', 'ends_time' => '18:00']))->assertCreated();

    $this->actingAs($clinica['recepcion']);
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente, ['recurrence' => ['frequency' => 'weekly', 'count' => 3]]))->assertCreated()
        ->assertJsonPath('meta.series.created', 2)->assertJsonPath('meta.series.skipped.0.date', $segunda);
});

it('el calendario pide los bloqueos por rango de días: solo los vigentes que lo tocan', function (): void {
    [$clinica] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $dia = CarbonImmutable::parse($agenda['date']);
    $this->actingAs($clinica['admin']);
    $this->postJson('/api/v1/scheduling/resource-blocks', bloqueoValido($agenda, ['ends_on' => $dia->addDays(2)->toDateString()]))->assertCreated();
    $quitado = $this->postJson('/api/v1/scheduling/resource-blocks', bloqueoValido($agenda, ['reason' => 'Se quitó']))->assertCreated()->json('data');
    $this->postJson("/api/v1/scheduling/resource-blocks/{$quitado['id']}/remove", ['lock_version' => $quitado['lock_version']])->assertOk();

    $this->actingAs($clinica['recepcion']);
    $lista = fn (string $desde, string $hasta) => $this->getJson("/api/v1/scheduling/resource-blocks?from={$desde}&to={$hasta}")->assertOk()->json('data');

    expect($lista($dia->toDateString(), $dia->toDateString()))->toHaveCount(1)
        ->and($lista($dia->addDays(2)->toDateString(), $dia->addDays(2)->toDateString()))->toHaveCount(1)
        ->and($lista($dia->addDays(3)->toDateString(), $dia->addDays(9)->toDateString()))->toHaveCount(0)
        ->and($lista($dia->subDays(9)->toDateString(), $dia->subDay()->toDateString()))->toHaveCount(0);
    $this->getJson("/api/v1/scheduling/resource-blocks?from={$agenda['date']}")->assertUnprocessable()->assertJsonValidationErrors('to');
});
