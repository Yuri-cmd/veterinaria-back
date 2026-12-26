<?php

use App\Modules\Scheduling\Models\Appointment;
use Illuminate\Support\Facades\DB;

// C06: dos recepcionistas que reservan a la vez el mismo consultorio no pueden duplicar el turno. La reserva bloquea
// (FOR UPDATE) la fila del recurso antes de revisar el cruce; aquí otra conexión sostiene ese candado, como lo haría
// una reserva en curso, y se comprueba que la segunda espera en vez de colarse.

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

it('una reserva espera el candado del consultorio y no se cuela mientras otra está en curso (C06)', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $this->actingAs($clinica['recepcion']);
    $cita = citaValida($agenda, $paciente, ['staff_id' => null]);

    /** @var array<string, mixed> $db */
    $db = config('database.connections.'.config('database.default'));
    $otra = new PDO("mysql:host={$db['host']};port={$db['port']};dbname={$db['database']}", (string) $db['username'], (string) $db['password']);
    $otra->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $otra->beginTransaction();
    $otra->prepare('select id from resources where id = ? for update')->execute([$agenda['resource']]);

    DB::statement('set session innodb_lock_wait_timeout = 1');
    $this->postJson('/api/v1/scheduling/appointments', $cita)->assertStatus(500);
    expect(Appointment::query()->withoutGlobalScopes()->count())->toBe(0);

    // Liberado el candado, la misma reserva entra; una tercera a la misma hora ya choca.
    $otra->rollBack();
    DB::statement('set session innodb_lock_wait_timeout = 50');
    $this->postJson('/api/v1/scheduling/appointments', $cita)->assertCreated();
    $otro = $this->postJson('/api/v1/patients', ['name' => 'Luna', 'species' => 'cat', 'owners' => [['client_id' => $this->getJson('/api/v1/clients')->json('data.0.id')]]])->assertCreated()->json('data.id');
    $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $otro, ['staff_id' => null]))->assertStatus(409)->assertJsonPath('code', 'appointment_conflict');
    expect(Appointment::query()->withoutGlobalScopes()->count())->toBe(1);
});
