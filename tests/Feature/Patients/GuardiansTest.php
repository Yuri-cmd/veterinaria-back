<?php

use App\Modules\Patients\Application\GuardianAccess;
use App\Modules\Patients\Domain\GuardianScope;
use App\Modules\Patients\Models\PatientOwner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

/** Registra a otra persona como cliente y devuelve su id. */
function otraPersona($test, string $documento = '70123456'): string
{
    return $test->postJson('/api/v1/clients', clienteValido([
        'document_number' => $documento, 'full_name' => 'Rosa Vega Díaz',
        'contacts' => [['type' => 'phone', 'value' => '955 111 222'], ['type' => 'email', 'value' => 'rosa.vega@correo.test']],
        'addresses' => [],
    ]))->assertCreated()->json('data.id');
}

/** @return array<string, mixed> */
function responsableValido(string $clienteId, array $override = []): array
{
    return ['client_id' => $clienteId, 'relationship' => 'family', 'can_pick_up' => true, 'evidence' => 'Firmó el formato de autorización', ...$override];
}

it('responsable alterno: recepción lo agrega con su alcance y respaldo, y aparece en la ficha', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $rosa = otraPersona($this);

    $this->postJson("/api/v1/patients/{$paciente}/guardians", responsableValido($rosa, ['can_receive_info' => true]))->assertCreated()
        ->assertJsonPath('data.client_id', $rosa)->assertJsonPath('data.full_name', 'Rosa Vega Díaz')->assertJsonPath('data.is_primary', false)
        ->assertJsonPath('data.can_pick_up', true)->assertJsonPath('data.can_receive_info', true)
        ->assertJsonPath('data.can_receive_results', false)->assertJsonPath('data.can_authorize_procedures', false)
        ->assertJsonPath('data.evidence', 'Firmó el formato de autorización')->assertJsonPath('data.status', 'active');

    $owners = $this->getJson("/api/v1/patients/{$paciente}")->assertOk()->json('data.owners');
    expect($owners)->toHaveCount(2)->and(collect($owners)->firstWhere('client_id', $rosa)['evidence'])->toBe('Firmó el formato de autorización');
});

it('responsable alterno: pide al menos una autorización, el respaldo y no repite a la persona', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $rosa = otraPersona($this);

    $this->postJson("/api/v1/patients/{$paciente}/guardians", responsableValido($rosa, ['can_pick_up' => false]))->assertUnprocessable()->assertJsonValidationErrors('can_pick_up');
    $this->postJson("/api/v1/patients/{$paciente}/guardians", responsableValido($rosa, ['evidence' => '']))->assertUnprocessable()->assertJsonValidationErrors('evidence');
    $this->postJson("/api/v1/patients/{$paciente}/guardians", responsableValido($rosa, ['relationship' => 'owner']))->assertUnprocessable()->assertJsonValidationErrors('relationship');
    $this->postJson("/api/v1/patients/{$paciente}/guardians", responsableValido($rosa, ['starts_at' => '2027-03-10', 'ends_at' => '2027-03-01']))->assertUnprocessable()->assertJsonValidationErrors('ends_at');

    $this->postJson("/api/v1/patients/{$paciente}/guardians", responsableValido($rosa))->assertCreated();
    $this->postJson("/api/v1/patients/{$paciente}/guardians", responsableValido($rosa))->assertStatus(409)->assertJsonPath('code', 'already_linked');
});

it('responsable alterno: no se puede agregar a quien no existe, a un cliente inactivo ni con término ya pasado', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $rosa = otraPersona($this);

    $this->postJson("/api/v1/patients/{$paciente}/guardians", responsableValido(str_repeat('0', 26)))->assertUnprocessable()->assertJsonValidationErrors('client_id');
    $this->postJson("/api/v1/patients/{$paciente}/guardians", responsableValido($rosa, ['ends_at' => CarbonImmutable::now()->subDays(5)->toDateString()]))->assertUnprocessable()->assertJsonValidationErrors('ends_at');
});

it('responsable alterno: se edita el alcance y se termina con fecha, sin borrar el historial', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $rosa = otraPersona($this);
    $this->postJson("/api/v1/patients/{$paciente}/guardians", responsableValido($rosa))->assertCreated();

    $this->putJson("/api/v1/patients/{$paciente}/guardians/{$rosa}", responsableValido($rosa, ['can_pick_up' => false, 'can_receive_results' => true, 'evidence' => 'Lo confirmó el titular por teléfono']))->assertOk()
        ->assertJsonPath('data.can_pick_up', false)->assertJsonPath('data.can_receive_results', true)->assertJsonPath('data.evidence', 'Lo confirmó el titular por teléfono');

    $this->postJson("/api/v1/patients/{$paciente}/guardians/{$rosa}/end")->assertOk()->assertJsonPath('data.status', 'ended')->assertJsonPath('data.ends_at', null);
    $this->postJson("/api/v1/patients/{$paciente}/guardians/{$rosa}/end")->assertStatus(409)->assertJsonPath('code', 'invalid_state');
    expect(PatientOwner::query()->withoutGlobalScopes()->where('client_id', $rosa)->count())->toBe(1);
});

it('responsable alterno: el titular principal no se toca desde aquí', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $titular = collect($this->getJson("/api/v1/patients/{$paciente}")->json('data.owners'))->firstWhere('is_primary', true)['client_id'];

    $this->putJson("/api/v1/patients/{$paciente}/guardians/{$titular}", responsableValido($titular))->assertStatus(409)->assertJsonPath('code', 'primary_owner');
    $this->postJson("/api/v1/patients/{$paciente}/guardians/{$titular}/end")->assertStatus(409)->assertJsonPath('code', 'primary_owner');
});

it('responsable alterno: un paciente fallecido no admite cambios', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $rosa = otraPersona($this);
    $this->actingAs($clinica['admin']);
    $version = $this->getJson("/api/v1/patients/{$paciente}")->json('data.lock_version');
    $this->postJson("/api/v1/patients/{$paciente}/death", ['lock_version' => $version, 'deceased_at' => CarbonImmutable::now()->subDay()->toDateString(), 'death_type' => 'natural'])->assertOk();

    $this->postJson("/api/v1/patients/{$paciente}/guardians", responsableValido($rosa))->assertStatus(409)->assertJsonPath('code', 'patient_deceased');
});

it('responsable alterno: quien solo consulta no cambia autorizaciones', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $rosa = otraPersona($this);

    $this->actingAs($clinica['tecnico']);
    $this->postJson("/api/v1/patients/{$paciente}/guardians", responsableValido($rosa))->assertForbidden();
});

it('responsable alterno: editar al paciente conserva el respaldo de las autorizaciones', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $rosa = otraPersona($this);
    $this->postJson("/api/v1/patients/{$paciente}/guardians", responsableValido($rosa, ['can_receive_info' => true]))->assertCreated();
    $ficha = $this->getJson("/api/v1/patients/{$paciente}")->json('data');

    $this->putJson("/api/v1/patients/{$paciente}", [
        'name' => 'Max', 'species' => 'dog', 'lock_version' => $ficha['lock_version'],
        'owners' => collect($ficha['owners'])->map(fn (array $owner): array => ['client_id' => $owner['client_id'], 'is_primary' => $owner['is_primary'], 'relationship' => $owner['relationship'], 'can_pick_up' => $owner['can_pick_up'], 'can_receive_info' => $owner['can_receive_info']])->all(),
    ])->assertOk();

    expect(PatientOwner::query()->withoutGlobalScopes()->where('client_id', $rosa)->value('evidence'))->toBe('Firmó el formato de autorización');
});

it('responsable alterno: la bitácora guarda quién y qué alcance, no el texto del respaldo', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $rosa = otraPersona($this);
    $this->postJson("/api/v1/patients/{$paciente}/guardians", responsableValido($rosa, ['evidence' => 'Texto libre muy particular']))->assertCreated();

    $registro = DB::table('audit_logs')->where('action', 'patient.guardian_added')->first();
    expect($registro)->not->toBeNull()->and(json_encode($registro))->not->toContain('Texto libre muy particular')->toContain($rosa);
});

// C08: un responsable alterno no accede a información sin autorización.
it('C08: cada alcance se concede por separado y el titular principal puede todo', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $rosa = otraPersona($this);
    $titular = collect($this->getJson("/api/v1/patients/{$paciente}")->json('data.owners'))->firstWhere('is_primary', true)['client_id'];
    $this->postJson("/api/v1/patients/{$paciente}/guardians", responsableValido($rosa))->assertCreated();
    $acceso = app(GuardianAccess::class);

    // Recoger ≠ recibir información ≠ recibir resultados ≠ autorizar procedimientos.
    expect($acceso->allows($paciente, $rosa, GuardianScope::PickUp))->toBeTrue()
        ->and($acceso->allows($paciente, $rosa, GuardianScope::ReceiveInfo))->toBeFalse()
        ->and($acceso->allows($paciente, $rosa, GuardianScope::ReceiveResults))->toBeFalse()
        ->and($acceso->allows($paciente, $rosa, GuardianScope::AuthorizeProcedures))->toBeFalse()
        ->and($acceso->scopesOf($paciente, $rosa))->toBe(['pick_up'])
        ->and($acceso->scopesOf($paciente, $titular))->toHaveCount(4)
        // Alguien sin vínculo con el paciente no tiene ningún alcance.
        ->and($acceso->allows($paciente, str_repeat('0', 26), GuardianScope::PickUp))->toBeFalse();
});

it('C08: fuera de la vigencia no hay alcance, y el último día todavía cuenta', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $rosa = otraPersona($this);
    $hoy = app(GuardianAccess::class)->today();
    $this->postJson("/api/v1/patients/{$paciente}/guardians", responsableValido($rosa, ['starts_at' => $hoy->addDays(2)->toDateString(), 'ends_at' => $hoy->addDays(4)->toDateString()]))->assertCreated()
        ->assertJsonPath('data.status', 'scheduled');
    $acceso = app(GuardianAccess::class);

    expect($acceso->allows($paciente, $rosa, GuardianScope::PickUp, $hoy))->toBeFalse()
        ->and($acceso->allows($paciente, $rosa, GuardianScope::PickUp, $hoy->addDays(2)))->toBeTrue()
        ->and($acceso->allows($paciente, $rosa, GuardianScope::PickUp, $hoy->addDays(4)))->toBeTrue()
        ->and($acceso->allows($paciente, $rosa, GuardianScope::PickUp, $hoy->addDays(5)))->toBeFalse();
});

it('C08: terminar la autorización la corta de inmediato', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $rosa = otraPersona($this);
    $this->postJson("/api/v1/patients/{$paciente}/guardians", responsableValido($rosa))->assertCreated();
    expect(app(GuardianAccess::class)->allows($paciente, $rosa, GuardianScope::PickUp))->toBeTrue();

    $this->postJson("/api/v1/patients/{$paciente}/guardians/{$rosa}/end")->assertOk();

    expect(app(GuardianAccess::class)->allows($paciente, $rosa, GuardianScope::PickUp))->toBeFalse();

    // Editarla es volver a concederla.
    $this->putJson("/api/v1/patients/{$paciente}/guardians/{$rosa}", responsableValido($rosa, ['evidence' => 'Renovó el formato']))->assertOk()->assertJsonPath('data.status', 'active');
    expect(app(GuardianAccess::class)->allows($paciente, $rosa, GuardianScope::PickUp))->toBeTrue();
});
