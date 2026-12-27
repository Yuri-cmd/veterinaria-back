<?php

use App\Models\User;
use App\Modules\Clients\Models\Client;
use App\Modules\Patients\Application\Events\PatientDeceased;
use App\Modules\Patients\Application\PatientAge;
use App\Modules\Patients\Models\Patient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

/**
 * @param  array<string, mixed>  $override
 * @return array<string, mixed>
 */
function pacienteValido(string $clienteId, array $override = []): array
{
    return ['name' => 'Max', 'species' => 'dog', 'breed' => 'dog_labrador_retriever', 'sex' => 'male', 'owners' => [['client_id' => $clienteId]], ...$override];
}

/** @return array{0: array<string, mixed>, 1: string} la clínica y el id de un cliente activo suyo */
function clinicaConCliente(): array
{
    $clinica = clinicaDeClientes();
    test()->actingAs($clinica['recepcion']);
    $cliente = test()->postJson('/api/v1/clients', clienteValido())->assertCreated()->json('data.id');

    return [$clinica, $cliente];
}

it('registra un paciente con código, titular con todos los permisos y auditoría', function (): void {
    [, $cliente] = clinicaConCliente();

    $respuesta = $this->postJson('/api/v1/patients', pacienteValido($cliente, ['birth_date' => '2020-05-10', 'birth_precision' => 'day', 'microchip' => '900 1234 5678 9012']))->assertCreated()
        ->assertJsonPath('data.code', 'PAC-000001')->assertJsonPath('data.status', 'active')->assertJsonPath('data.is_provisional', false)
        ->assertJsonPath('data.microchip', '900123456789012')->assertJsonPath('data.owners.0.is_primary', true)
        ->assertJsonPath('data.owners.0.can_authorize_procedures', true)->assertJsonPath('data.owners.0.full_name', 'José Pérez Quispe');

    expect($respuesta->json('data.age'))->not->toBeNull();
    expect(DB::table('audit_logs')->where('auditable_type', 'like', '%Patient')->where('action', 'created')->exists())->toBeTrue();

    $segundo = $this->postJson('/api/v1/patients', pacienteValido($cliente, ['name' => 'Luna']))->assertCreated();
    expect($segundo->json('data.code'))->toBe('PAC-000002');
});

it('valida especie, raza, sexo, nacimiento, microchip y titulares', function (): void {
    [, $cliente] = clinicaConCliente();

    $this->postJson('/api/v1/patients', pacienteValido($cliente, ['species' => 'unicornio']))->assertStatus(422)->assertJsonValidationErrors('species');
    $this->postJson('/api/v1/patients', pacienteValido($cliente, ['species' => 'cat']))->assertStatus(422)->assertJsonValidationErrors('breed');
    $this->postJson('/api/v1/patients', pacienteValido($cliente, ['sex' => 'otro']))->assertStatus(422)->assertJsonValidationErrors('sex');
    $this->postJson('/api/v1/patients', pacienteValido($cliente, ['birth_date' => now()->addDay()->toDateString(), 'birth_precision' => 'day']))->assertStatus(422)->assertJsonValidationErrors('birth_date');
    $this->postJson('/api/v1/patients', pacienteValido($cliente, ['microchip' => '123']))->assertStatus(422)->assertJsonValidationErrors('microchip');
    $this->postJson('/api/v1/patients', pacienteValido($cliente, ['owners' => []]))->assertStatus(422)->assertJsonValidationErrors('owners');
    $this->postJson('/api/v1/patients', pacienteValido($cliente, ['owners' => [['client_id' => $cliente], ['client_id' => $cliente]]]))->assertStatus(422)->assertJsonValidationErrors('owners');
    $this->postJson('/api/v1/patients', ['species' => 'dog', 'owners' => [['client_id' => $cliente]]])->assertStatus(422)->assertJsonValidationErrors('name');
});

it('rechaza un cliente de otra clínica o inactivo como titular', function (): void {
    [$alfa, $cliente] = clinicaConCliente();
    $zeta = clinicaDeClientes('20987654321', 'zeta');
    $this->actingAs($zeta['recepcion']);
    $ajeno = $this->postJson('/api/v1/clients', clienteValido(['document_number' => '70000001', 'full_name' => 'Ana Torres']))->assertCreated()->json('data.id');

    $this->actingAs($alfa['recepcion']);
    $this->postJson('/api/v1/patients', pacienteValido($ajeno))->assertStatus(422)->assertJsonValidationErrors('owners.0.client_id');

    $this->putJson("/api/v1/clients/{$cliente}", ['status' => 'inactive', 'lock_version' => 0])->assertOk();
    $this->postJson('/api/v1/patients', pacienteValido($cliente))->assertStatus(422)->assertJsonValidationErrors('owners.0.client_id');
});

it('el microchip es único por clínica y el error nombra al otro paciente', function (): void {
    [, $cliente] = clinicaConCliente();
    $this->postJson('/api/v1/patients', pacienteValido($cliente, ['microchip' => '900123456789012']))->assertCreated();

    $this->postJson('/api/v1/patients', pacienteValido($cliente, ['name' => 'Otro', 'microchip' => '900123456789012']))->assertStatus(422)
        ->assertJsonPath('errors.microchip.0', 'Ese microchip ya está registrado en Max (PAC-000001).');
});

it('guarda nacimiento parcial con el día 1 y muestra la edad como aproximada', function (): void {
    [, $cliente] = clinicaConCliente();

    $porAnio = $this->postJson('/api/v1/patients', pacienteValido($cliente, ['birth_date' => '2021-08-17', 'birth_precision' => 'year', 'birth_estimated' => true]))->assertCreated();
    expect($porAnio->json('data.birth_date'))->toBe('2021-01-01')->and($porAnio->json('data.age'))->toEndWith('aprox.')->and($porAnio->json('data.birth_estimated'))->toBeTrue();

    $porMes = $this->postJson('/api/v1/patients', pacienteValido($cliente, ['name' => 'Luna', 'birth_date' => '2021-08-17', 'birth_precision' => 'month']))->assertCreated();
    expect($porMes->json('data.birth_date'))->toBe('2021-08-01');

    $desconocido = $this->postJson('/api/v1/patients', pacienteValido($cliente, ['name' => 'Rex', 'birth_date' => '2021-08-17']))->assertCreated();
    expect($desconocido->json('data.birth_date'))->toBeNull()->and($desconocido->json('data.age'))->toBeNull();
});

it('calcula la edad con la fecha de hoy', function (): void {
    $hoy = CarbonImmutable::parse('2026-12-25');

    expect(PatientAge::label(CarbonImmutable::parse('2024-12-25'), 'day', $hoy))->toBe('2 años')
        ->and(PatientAge::label(CarbonImmutable::parse('2024-10-25'), 'day', $hoy))->toBe('2 años y 2 meses')
        ->and(PatientAge::label(CarbonImmutable::parse('2026-10-25'), 'day', $hoy))->toBe('2 meses')
        ->and(PatientAge::label(CarbonImmutable::parse('2026-12-20'), 'day', $hoy))->toBe('5 días')
        ->and(PatientAge::label(CarbonImmutable::parse('2024-01-01'), 'year', $hoy))->toBe('2 años aprox.')
        ->and(PatientAge::label(CarbonImmutable::parse('2027-01-01'), 'day', $hoy))->toBeNull()
        ->and(PatientAge::label(null, 'unknown', $hoy))->toBeNull();
});

it('busca por nombre, código, microchip o titular, sin distinguir tildes', function (): void {
    [, $cliente] = clinicaConCliente();
    $this->postJson('/api/v1/patients', pacienteValido($cliente, ['name' => 'Peluchín', 'microchip' => '900123456789012']))->assertCreated();
    $this->postJson('/api/v1/patients', pacienteValido($cliente, ['name' => 'Luna']))->assertCreated();

    expect($this->getJson('/api/v1/patients')->assertOk()->json('data'))->toHaveCount(2);
    expect($this->getJson('/api/v1/patients?q=peluchin')->json('data'))->toHaveCount(1)
        ->and($this->getJson('/api/v1/patients?q=PAC-000002')->json('data.0.name'))->toBe('Luna')
        ->and($this->getJson('/api/v1/patients?q=123456789')->json('data.0.name'))->toBe('Peluchín')
        ->and($this->getJson('/api/v1/patients?q=jose perez')->json('data'))->toHaveCount(2)
        ->and($this->getJson('/api/v1/patients?q=inexistente')->json('data'))->toBe([]);
    expect($this->getJson('/api/v1/patients?q=luna')->json('data.0.primary_owner.full_name'))->toBe('José Pérez Quispe');
});

it('edita con la versión, reemplaza titulares y rechaza una versión vieja', function (): void {
    [$clinica, $cliente] = clinicaConCliente();
    $otro = $this->postJson('/api/v1/clients', clienteValido(['document_number' => '70000002', 'full_name' => 'Ana Torres', 'contacts' => [['type' => 'phone', 'value' => '911222333']]]))->assertCreated()->json('data.id');
    $paciente = $this->postJson('/api/v1/patients', pacienteValido($cliente))->assertCreated()->json('data');

    $editado = $this->putJson("/api/v1/patients/{$paciente['id']}", [
        'lock_version' => $paciente['lock_version'], 'name' => 'Max Jr.',
        'owners' => [['client_id' => $cliente, 'is_primary' => true], ['client_id' => $otro, 'relationship' => 'caretaker', 'can_pick_up' => true]],
    ])->assertOk()->assertJsonPath('data.name', 'Max Jr.');

    $dueños = collect($editado->json('data.owners'));
    expect($dueños)->toHaveCount(2)
        ->and($dueños->firstWhere('client_id', $otro)['can_pick_up'])->toBeTrue()
        ->and($dueños->firstWhere('client_id', $otro)['can_authorize_procedures'])->toBeFalse()
        ->and($dueños->firstWhere('client_id', $otro)['can_receive_results'])->toBeFalse();
    expect(DB::table('audit_logs')->where('action', 'patient.owners_changed')->exists())->toBeTrue();

    $this->putJson("/api/v1/patients/{$paciente['id']}", ['lock_version' => $paciente['lock_version'], 'name' => 'Otro nombre'])->assertStatus(409)->assertJsonPath('code', 'stale_record');
    expect(Patient::query()->whereKey($paciente['id'])->value('name'))->toBe('Max Jr.');
    expect($clinica['recepcion'])->toBeInstanceOf(User::class);
});

it('el peso es una serie de eventos fechados que solo se agrega', function (): void {
    [, $cliente] = clinicaConCliente();
    $paciente = $this->postJson('/api/v1/patients', pacienteValido($cliente))->assertCreated()->json('data.id');

    $this->postJson("/api/v1/patients/{$paciente}/weights", ['weight_kg' => 12.5, 'measured_at' => '2026-12-01T10:00:00Z'])->assertOk();
    $respuesta = $this->postJson("/api/v1/patients/{$paciente}/weights", ['weight_kg' => 13.2, 'note' => 'Después del almuerzo'])->assertOk();

    expect($respuesta->json('data.weights'))->toHaveCount(2)->and($respuesta->json('data.weights.0.weight_kg'))->toBe('13.200');
    $this->postJson("/api/v1/patients/{$paciente}/weights", ['weight_kg' => 0])->assertStatus(422);
    $this->postJson("/api/v1/patients/{$paciente}/weights", ['weight_kg' => 5, 'measured_at' => now()->addDays(2)->toIso8601String()])->assertStatus(422)->assertJsonPath('code', 'invalid_weight_date');
});

it('C13: el fallecimiento conserva el expediente, bloquea la ficha y avisa a los demás módulos', function (): void {
    Event::fake([PatientDeceased::class]);
    [, $cliente] = clinicaConCliente();
    $paciente = $this->postJson('/api/v1/patients', pacienteValido($cliente))->assertCreated()->json('data');

    $muerto = $this->postJson("/api/v1/patients/{$paciente['id']}/death", [
        'lock_version' => $paciente['lock_version'], 'deceased_at' => '2026-12-20T15:30:00Z', 'death_type' => 'euthanasia', 'death_cause' => 'Insuficiencia renal', 'death_place' => 'Clínica',
    ])->assertOk()->assertJsonPath('data.status', 'deceased')->assertJsonPath('data.death.type', 'euthanasia');

    Event::assertDispatched(PatientDeceased::class, fn (PatientDeceased $evento): bool => $evento->patientId === $paciente['id']);
    expect(DB::table('audit_logs')->where('action', 'patient.death_registered')->exists())->toBeTrue();
    expect($this->getJson("/api/v1/patients/{$paciente['id']}")->assertOk()->json('data.name'))->toBe('Max');
    expect($this->getJson('/api/v1/patients')->json('data'))->toBe([])
        ->and($this->getJson('/api/v1/patients?status=deceased')->json('data'))->toHaveCount(1);

    $this->putJson("/api/v1/patients/{$paciente['id']}", ['lock_version' => $muerto->json('data.lock_version'), 'name' => 'Cambio'])->assertStatus(409)->assertJsonPath('code', 'patient_deceased');
    $this->postJson("/api/v1/patients/{$paciente['id']}/weights", ['weight_kg' => 5])->assertStatus(409)->assertJsonPath('code', 'patient_deceased');
    $this->postJson("/api/v1/patients/{$paciente['id']}/death", ['lock_version' => $muerto->json('data.lock_version'), 'deceased_at' => '2026-12-21', 'death_type' => 'natural'])->assertStatus(409);
});

it('no registra un fallecimiento en el futuro ni con un tipo desconocido', function (): void {
    [, $cliente] = clinicaConCliente();
    $paciente = $this->postJson('/api/v1/patients', pacienteValido($cliente))->assertCreated()->json('data');

    $this->postJson("/api/v1/patients/{$paciente['id']}/death", ['lock_version' => 0, 'deceased_at' => now()->addDay()->toIso8601String(), 'death_type' => 'natural'])->assertStatus(422)->assertJsonPath('code', 'invalid_death_date');
    $this->postJson("/api/v1/patients/{$paciente['id']}/death", ['lock_version' => 0, 'deceased_at' => '2026-12-20', 'death_type' => 'raro'])->assertStatus(422)->assertJsonValidationErrors('death_type');
});

it('revertir un fallecimiento es solo de la dirección médica y exige motivo', function (): void {
    [$clinica, $cliente] = clinicaConCliente();
    $paciente = $this->postJson('/api/v1/patients', pacienteValido($cliente))->assertCreated()->json('data');
    $muerto = $this->postJson("/api/v1/patients/{$paciente['id']}/death", ['lock_version' => $paciente['lock_version'], 'deceased_at' => '2026-12-20', 'death_type' => 'natural'])->assertOk()->json('data');

    $this->postJson("/api/v1/patients/{$paciente['id']}/reverse-death", ['lock_version' => $muerto['lock_version'], 'reason' => 'Se registró al paciente equivocado.'])->assertForbidden();

    app(PermissionRegistrar::class)->setPermissionsTeamId($clinica['organization']->id);
    $director = User::query()->create(['name' => 'Dirección', 'email' => 'direccion@alfa.test', 'password' => 'secreto-123', 'status' => User::STATUS_ACTIVE, 'organization_id' => $clinica['organization']->id]);
    $director->assignRole('medical_director');
    $this->actingAs($director);

    $this->postJson("/api/v1/patients/{$paciente['id']}/reverse-death", ['lock_version' => $muerto['lock_version'], 'reason' => 'corto'])->assertStatus(422)->assertJsonValidationErrors('reason');
    $this->postJson("/api/v1/patients/{$paciente['id']}/reverse-death", ['lock_version' => $muerto['lock_version'], 'reason' => 'Se registró al paciente equivocado.'])->assertOk()
        ->assertJsonPath('data.status', 'active')->assertJsonPath('data.death', null);
    expect(DB::table('audit_logs')->where('action', 'patient.death_reversed')->value('reason'))->toBe('Se registró al paciente equivocado.');
});

it('quien solo consulta ve a los pacientes y no puede crearlos ni editarlos', function (): void {
    [$clinica, $cliente] = clinicaConCliente();
    $paciente = $this->postJson('/api/v1/patients', pacienteValido($cliente))->assertCreated()->json('data');

    $this->actingAs($clinica['tecnico']);
    $this->getJson('/api/v1/patients')->assertOk();
    $this->getJson("/api/v1/patients/{$paciente['id']}")->assertOk();
    $this->postJson('/api/v1/patients', pacienteValido($cliente, ['name' => 'Otro']))->assertForbidden();
    $this->putJson("/api/v1/patients/{$paciente['id']}", ['lock_version' => 0, 'name' => 'X'])->assertForbidden();
    $this->postJson("/api/v1/patients/{$paciente['id']}/weights", ['weight_kg' => 5])->assertForbidden();
    $this->postJson("/api/v1/patients/{$paciente['id']}/death", ['lock_version' => 0, 'deceased_at' => '2026-12-20', 'death_type' => 'natural'])->assertForbidden();
});

it('cada consulta de una ficha queda en el registro de accesos', function (): void {
    [, $cliente] = clinicaConCliente();
    $paciente = $this->postJson('/api/v1/patients', pacienteValido($cliente))->assertCreated()->json('data.id');

    $this->getJson("/api/v1/patients/{$paciente}")->assertOk();

    expect(DB::table('access_logs')->where('resource_type', 'patient')->where('resource_id', $paciente)->exists())->toBeTrue();
    expect(Client::query()->count())->toBe(1);
});
