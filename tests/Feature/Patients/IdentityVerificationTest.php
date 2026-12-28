<?php

use App\Modules\Patients\Models\IdentityVerification;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

/** Titular y una persona autorizada solo para recoger: devuelve [clinica, paciente, titular, rosa]. */
function pacienteConResponsable($test): array
{
    [$clinica, $paciente] = clinicaConPaciente($test);
    $titular = collect($test->getJson("/api/v1/patients/{$paciente}")->json('data.owners'))->firstWhere('is_primary', true)['client_id'];
    $rosa = $test->postJson('/api/v1/clients', clienteValido([
        'document_number' => '70123456', 'full_name' => 'Rosa Vega Díaz',
        'contacts' => [['type' => 'phone', 'value' => '955 111 222']], 'addresses' => [],
    ]))->assertCreated()->json('data.id');
    $test->postJson("/api/v1/patients/{$paciente}/guardians", ['client_id' => $rosa, 'relationship' => 'family', 'can_pick_up' => true, 'evidence' => 'Firmó el formato'])->assertCreated();

    return [$clinica, $paciente, $titular, $rosa];
}

/** @return array<string, mixed> */
function verificacion(array $override = []): array
{
    return ['scope' => 'receive_info', 'channel' => 'phone', 'method' => 'document_and_pet', ...$override];
}

it('R14: el titular se verifica y se registra quién, cómo y cuándo', function (): void {
    [$clinica, $paciente, $titular] = pacienteConResponsable($this);

    $this->postJson("/api/v1/patients/{$paciente}/verifications", verificacion(['client_id' => $titular, 'note' => 'Dijo el nombre de la mascota']))->assertCreated()
        ->assertJsonPath('data.outcome', 'verified')->assertJsonPath('data.authorized', true)->assertJsonPath('data.reason', null)
        ->assertJsonPath('data.person.name', 'José Pérez Quispe')->assertJsonPath('data.scope_label', 'Recibir información')
        ->assertJsonPath('data.verified_by.name', 'Receptionist')->assertJsonPath('data.method', 'document_and_pet');

    expect(IdentityVerification::query()->withoutGlobalScopes()->count())->toBe(1);
});

// C08: un responsable alterno no accede a información sin autorización.
it('C08: un responsable que solo puede recoger no recibe información ni resultados', function (): void {
    [$clinica, $paciente, , $rosa] = pacienteConResponsable($this);

    $this->postJson("/api/v1/patients/{$paciente}/verifications", verificacion(['client_id' => $rosa, 'scope' => 'receive_info']))->assertCreated()
        ->assertJsonPath('data.authorized', false)->assertJsonPath('data.outcome', 'denied')->assertJsonPath('data.reason', 'No tiene autorización para: Recibir información.');
    $this->postJson("/api/v1/patients/{$paciente}/verifications", verificacion(['client_id' => $rosa, 'scope' => 'receive_results']))->assertCreated()->assertJsonPath('data.authorized', false);
    $this->postJson("/api/v1/patients/{$paciente}/verifications", verificacion(['client_id' => $rosa, 'scope' => 'authorize_procedures']))->assertCreated()->assertJsonPath('data.authorized', false);
    $this->postJson("/api/v1/patients/{$paciente}/verifications", verificacion(['client_id' => $rosa, 'scope' => 'pick_up', 'channel' => 'in_person', 'method' => 'in_person_id']))->assertCreated()
        ->assertJsonPath('data.authorized', true);
});

it('R14: quien no figura como responsable queda denegado y también se registra', function (): void {
    [$clinica, $paciente] = pacienteConResponsable($this);
    $ajena = $this->postJson('/api/v1/clients', clienteValido([
        'document_number' => '70999888', 'full_name' => 'Pedro Ajeno',
        'contacts' => [['type' => 'phone', 'value' => '944 333 222']], 'addresses' => [],
    ]))->assertCreated()->json('data.id');

    $this->postJson("/api/v1/patients/{$paciente}/verifications", verificacion(['client_id' => $ajena]))->assertCreated()
        ->assertJsonPath('data.authorized', false)->assertJsonPath('data.reason', 'No figura como responsable de este paciente.');
    // Alguien que ni siquiera es cliente de la clínica: nada que verificar.
    $this->postJson("/api/v1/patients/{$paciente}/verifications", verificacion())->assertCreated()
        ->assertJsonPath('data.authorized', false)->assertJsonPath('data.person', null);

    expect(IdentityVerification::query()->withoutGlobalScopes()->where('outcome', 'denied')->count())->toBe(2);
});

it('R14: una autorización terminada o fuera de vigencia no sirve', function (): void {
    [$clinica, $paciente, , $rosa] = pacienteConResponsable($this);
    $this->postJson("/api/v1/patients/{$paciente}/guardians/{$rosa}/end")->assertOk();

    $this->postJson("/api/v1/patients/{$paciente}/verifications", verificacion(['client_id' => $rosa, 'scope' => 'pick_up']))->assertCreated()
        ->assertJsonPath('data.authorized', false)->assertJsonPath('data.reason', 'Su autorización no está vigente.');
});

it('R14: avisa si el número desde el que llaman no está en la ficha de esa persona', function (): void {
    [$clinica, $paciente, , $rosa] = pacienteConResponsable($this);

    $this->postJson("/api/v1/patients/{$paciente}/verifications", verificacion(['client_id' => $rosa, 'scope' => 'pick_up', 'caller_phone' => '955 111 222']))->assertCreated()
        ->assertJsonPath('data.phone_matches', true)->assertJsonPath('data.caller_phone', '***222');
    $this->postJson("/api/v1/patients/{$paciente}/verifications", verificacion(['client_id' => $rosa, 'scope' => 'pick_up', 'caller_phone' => '988 777 666']))->assertCreated()
        ->assertJsonPath('data.phone_matches', false)->assertJsonPath('data.authorized', true);
    $this->postJson("/api/v1/patients/{$paciente}/verifications", verificacion(['client_id' => $rosa, 'scope' => 'pick_up']))->assertCreated()->assertJsonPath('data.phone_matches', null);
    $this->postJson("/api/v1/patients/{$paciente}/verifications", verificacion(['client_id' => $rosa, 'caller_phone' => 'abc']))->assertUnprocessable()->assertJsonValidationErrors('caller_phone');
});

it('R14: valida alcance, canal y método', function (): void {
    [$clinica, $paciente, $titular] = pacienteConResponsable($this);

    $this->postJson("/api/v1/patients/{$paciente}/verifications", ['client_id' => $titular])->assertUnprocessable()->assertJsonValidationErrors(['scope', 'channel', 'method']);
    $this->postJson("/api/v1/patients/{$paciente}/verifications", verificacion(['client_id' => $titular, 'scope' => 'todo']))->assertUnprocessable()->assertJsonValidationErrors('scope');
    $this->postJson("/api/v1/patients/{$paciente}/verifications", verificacion(['client_id' => str_repeat('0', 26)]))->assertUnprocessable()->assertJsonValidationErrors('client_id');
});

it('R14: el historial lista lo último primero y quien solo consulta no registra', function (): void {
    [$clinica, $paciente, $titular, $rosa] = pacienteConResponsable($this);
    $this->postJson("/api/v1/patients/{$paciente}/verifications", verificacion(['client_id' => $titular]))->assertCreated();
    $this->postJson("/api/v1/patients/{$paciente}/verifications", verificacion(['client_id' => $rosa]))->assertCreated();

    $this->getJson("/api/v1/patients/{$paciente}/verifications")->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.person.name', 'Rosa Vega Díaz');

    $this->actingAs($clinica['tecnico']);
    $this->getJson("/api/v1/patients/{$paciente}/verifications")->assertOk()->assertJsonCount(2, 'data');
    $this->postJson("/api/v1/patients/{$paciente}/verifications", verificacion(['client_id' => $titular]))->assertForbidden();
});

it('R14: la bitácora guarda el resultado, no el texto libre ni el teléfono', function (): void {
    [$clinica, $paciente, , $rosa] = pacienteConResponsable($this);
    $this->postJson("/api/v1/patients/{$paciente}/verifications", verificacion(['client_id' => $rosa, 'caller_phone' => '955 111 222', 'note' => 'Nota muy particular']))->assertCreated();

    $registro = DB::table('audit_logs')->where('action', 'patient.identity_denied')->first();
    expect($registro)->not->toBeNull()->and(json_encode($registro))->not->toContain('Nota muy particular')->not->toContain('955 111 222')->not->toContain('955111222')->toContain($rosa);
});
