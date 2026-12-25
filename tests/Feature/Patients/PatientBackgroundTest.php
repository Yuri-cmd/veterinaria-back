<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

/** Persona de la clínica con un rol base (el equipo de permisos es la clínica). */
function personaConRol(array $clinica, string $email, string $rol): User
{
    app(PermissionRegistrar::class)->setPermissionsTeamId($clinica['organization']->id);
    $user = User::query()->create([
        'name' => ucfirst($rol), 'email' => $email, 'password' => 'secreto-123',
        'status' => User::STATUS_ACTIVE, 'organization_id' => $clinica['organization']->id,
    ]);
    $user->assignRole($rol);

    return $user;
}

/** @return array{0: array<string, mixed>, 1: string} la clínica y el id de un paciente suyo */
function clinicaConPaciente(string $ruc = '20123456786', string $prefijo = 'alfa'): array
{
    $clinica = clinicaDeClientes($ruc, $prefijo);
    test()->actingAs($clinica['recepcion']);
    $cliente = test()->postJson('/api/v1/clients', clienteValido(['document_number' => $prefijo === 'alfa' ? '45678912' : '70000001']))->assertCreated()->json('data.id');
    $paciente = test()->postJson('/api/v1/patients', ['name' => 'Max', 'species' => 'dog', 'owners' => [['client_id' => $cliente]]])->assertCreated()->json('data.id');

    return [$clinica, $paciente];
}

it('el personal clínico registra antecedentes sin confirmar y el veterinario los confirma', function (): void {
    [$clinica, $paciente] = clinicaConPaciente();
    $enfermera = personaConRol($clinica, 'enfermera@alfa.test', 'nurse_assistant');
    $vet = personaConRol($clinica, 'vet@alfa.test', 'veterinarian');

    $this->actingAs($enfermera);
    $item = $this->postJson("/api/v1/patients/{$paciente}/history", [
        'kind' => 'surgical', 'title' => 'Cirugía de cadera', 'detail' => 'Operado en 2022 en otra clínica.', 'occurred_on' => '2022-03-10', 'source' => 'owner',
    ])->assertCreated()->assertJsonPath('data.status', 'active')->assertJsonPath('data.confirmed_at', null)->assertJsonPath('data.created_by.name', 'Nurse_assistant')->json('data');

    // La enfermera no confirma: es de un profesional.
    $this->postJson("/api/v1/patients/{$paciente}/history/{$item['id']}/confirm", ['lock_version' => $item['lock_version']])->assertForbidden();

    $this->actingAs($vet);
    $confirmado = $this->postJson("/api/v1/patients/{$paciente}/history/{$item['id']}/confirm", ['lock_version' => $item['lock_version']])->assertOk()
        ->assertJsonPath('data.confirmed_by.name', 'Veterinarian')->json('data');
    expect($confirmado['confirmed_at'])->not->toBeNull();

    $this->getJson("/api/v1/patients/{$paciente}/background")->assertOk()->assertJsonCount(1, 'data.history')->assertJsonPath('data.history.0.title', 'Cirugía de cadera');
    expect(DB::table('access_logs')->where('resource_type', 'patient_background')->where('resource_id', $paciente)->exists())->toBeTrue();
});

it('quien puede confirmar deja el dato verificado desde el alta; quien no puede, no', function (): void {
    [$clinica, $paciente] = clinicaConPaciente();
    $enfermera = personaConRol($clinica, 'enfermera@alfa.test', 'nurse_assistant');
    $vet = personaConRol($clinica, 'vet@alfa.test', 'veterinarian');
    $cuerpo = ['kind' => 'chronic', 'title' => 'Dermatitis atópica', 'source' => 'own_clinic', 'confirm' => true];

    $this->actingAs($enfermera);
    $this->postJson("/api/v1/patients/{$paciente}/history", $cuerpo)->assertForbidden()->assertJsonPath('code', 'confirm_forbidden');

    $this->actingAs($vet);
    $this->postJson("/api/v1/patients/{$paciente}/history", $cuerpo)->assertCreated()->assertJsonPath('data.confirmed_by.name', 'Veterinarian');
});

it('cambiar el contenido de un antecedente confirmado quita la confirmación, y marcarlo resuelto no', function (): void {
    [$clinica, $paciente] = clinicaConPaciente();
    $vet = personaConRol($clinica, 'vet@alfa.test', 'veterinarian');
    $this->actingAs($vet);
    $item = $this->postJson("/api/v1/patients/{$paciente}/history", ['kind' => 'medical', 'title' => 'Otitis', 'source' => 'own_clinic', 'confirm' => true])->assertCreated()->json('data');

    $resuelto = $this->putJson("/api/v1/patients/{$paciente}/history/{$item['id']}", [
        'kind' => 'medical', 'title' => 'Otitis', 'source' => 'own_clinic', 'status' => 'resolved', 'lock_version' => $item['lock_version'],
    ])->assertOk()->assertJsonPath('data.status', 'resolved')->json('data');
    expect($resuelto['confirmed_at'])->not->toBeNull();

    $this->putJson("/api/v1/patients/{$paciente}/history/{$item['id']}", [
        'kind' => 'medical', 'title' => 'Otitis crónica', 'source' => 'own_clinic', 'lock_version' => $resuelto['lock_version'],
    ])->assertOk()->assertJsonPath('data.confirmed_at', null)->assertJsonPath('data.confirmed_by', null);
});

it('lo registrado por error no se borra: se marca con su motivo y ya no se confirma', function (): void {
    [$clinica, $paciente] = clinicaConPaciente();
    $this->actingAs(personaConRol($clinica, 'vet@alfa.test', 'veterinarian'));
    $item = $this->postJson("/api/v1/patients/{$paciente}/history", ['kind' => 'other', 'title' => 'Dato equivocado', 'source' => 'owner'])->assertCreated()->json('data');
    $ruta = "/api/v1/patients/{$paciente}/history/{$item['id']}";
    $base = ['kind' => 'other', 'title' => 'Dato equivocado', 'source' => 'owner', 'lock_version' => $item['lock_version']];

    $this->putJson($ruta, [...$base, 'status' => 'entered_in_error'])->assertStatus(422)->assertJsonValidationErrors('status_reason');
    $marcado = $this->putJson($ruta, [...$base, 'status' => 'entered_in_error', 'status_reason' => 'Era de otro paciente'])->assertOk()
        ->assertJsonPath('data.status', 'entered_in_error')->assertJsonPath('data.status_reason', 'Era de otro paciente')->json('data');

    $this->postJson("{$ruta}/confirm", ['lock_version' => $marcado['lock_version']])->assertStatus(409)->assertJsonPath('code', 'record_entered_in_error');
    $this->getJson("/api/v1/patients/{$paciente}/background")->assertJsonCount(1, 'data.history');
});

it('valida tipo, fuente, título y que la fecha no sea futura', function (): void {
    [$clinica, $paciente] = clinicaConPaciente();
    $this->actingAs(personaConRol($clinica, 'vet@alfa.test', 'veterinarian'));
    $ok = ['kind' => 'medical', 'title' => 'Otitis', 'source' => 'owner'];

    $this->postJson("/api/v1/patients/{$paciente}/history", [...$ok, 'kind' => 'inventado'])->assertStatus(422)->assertJsonValidationErrors('kind');
    $this->postJson("/api/v1/patients/{$paciente}/history", [...$ok, 'source' => 'rumor'])->assertStatus(422)->assertJsonValidationErrors('source');
    $this->postJson("/api/v1/patients/{$paciente}/history", [...$ok, 'title' => 'ab'])->assertStatus(422)->assertJsonValidationErrors('title');
    $this->postJson("/api/v1/patients/{$paciente}/history", [...$ok, 'occurred_on' => now()->addDay()->toDateString()])->assertStatus(422)->assertJsonValidationErrors('occurred_on');
});

it('registra alergias por sustancia y no deja duplicar una activa, aunque cambien tildes o mayúsculas', function (): void {
    [$clinica, $paciente] = clinicaConPaciente();
    $this->actingAs(personaConRol($clinica, 'vet@alfa.test', 'veterinarian'));
    $alergia = ['category' => 'drug', 'substance' => 'Penicilina', 'severity' => 'severe', 'reaction' => 'Urticaria y vómitos', 'source' => 'owner'];

    $primera = $this->postJson("/api/v1/patients/{$paciente}/allergies", $alergia)->assertCreated()->assertJsonPath('data.severity', 'severe')->json('data');
    $this->postJson("/api/v1/patients/{$paciente}/allergies", [...$alergia, 'substance' => '  PENICILINA '])->assertStatus(422)->assertJsonValidationErrors('substance');
    // Otra categoría con el mismo nombre es otra alergia.
    $this->postJson("/api/v1/patients/{$paciente}/allergies", [...$alergia, 'category' => 'food'])->assertCreated();

    // Si se marca resuelta, se puede volver a registrar.
    $this->putJson("/api/v1/patients/{$paciente}/allergies/{$primera['id']}", [...$alergia, 'status' => 'resolved', 'lock_version' => $primera['lock_version']])->assertOk();
    $this->postJson("/api/v1/patients/{$paciente}/allergies", $alergia)->assertCreated();

    $this->postJson("/api/v1/patients/{$paciente}/allergies", [...$alergia, 'substance' => 'Amoxicilina', 'severity' => 'fatal'])->assertStatus(422)->assertJsonValidationErrors('severity');
});

it('dos personas editando la misma alergia: la segunda recibe el conflicto de versión', function (): void {
    [$clinica, $paciente] = clinicaConPaciente();
    $this->actingAs(personaConRol($clinica, 'vet@alfa.test', 'veterinarian'));
    $alergia = ['category' => 'drug', 'substance' => 'Penicilina', 'severity' => 'mild', 'source' => 'owner'];
    $creada = $this->postJson("/api/v1/patients/{$paciente}/allergies", $alergia)->assertCreated()->json('data');
    $ruta = "/api/v1/patients/{$paciente}/allergies/{$creada['id']}";

    $this->putJson($ruta, [...$alergia, 'severity' => 'severe', 'lock_version' => $creada['lock_version']])->assertOk();
    $this->putJson($ruta, [...$alergia, 'severity' => 'moderate', 'lock_version' => $creada['lock_version']])->assertStatus(409)->assertJsonPath('code', 'stale_record');
});

it('un paciente fallecido no recibe cambios en sus antecedentes ni alergias', function (): void {
    [$clinica, $paciente] = clinicaConPaciente();
    $this->actingAs(personaConRol($clinica, 'vet@alfa.test', 'veterinarian'));
    $version = $this->getJson("/api/v1/patients/{$paciente}")->assertOk()->json('data.lock_version');
    $this->postJson("/api/v1/patients/{$paciente}/death", ['lock_version' => $version, 'deceased_at' => '2026-12-20T15:30', 'death_type' => 'natural'])->assertOk();

    $this->postJson("/api/v1/patients/{$paciente}/history", ['kind' => 'other', 'title' => 'Dato tardío', 'source' => 'owner'])->assertStatus(409)->assertJsonPath('code', 'patient_deceased');
    $this->postJson("/api/v1/patients/{$paciente}/allergies", ['category' => 'drug', 'substance' => 'Penicilina', 'severity' => 'mild', 'source' => 'owner'])->assertStatus(409);
    $this->getJson("/api/v1/patients/{$paciente}/background")->assertOk();
});

it('recepción no ve la información clínica; el auditor solo la consulta', function (): void {
    [$clinica, $paciente] = clinicaConPaciente();
    $this->actingAs($clinica['recepcion']);
    $this->getJson("/api/v1/patients/{$paciente}/background")->assertForbidden();
    $this->postJson("/api/v1/patients/{$paciente}/allergies", ['category' => 'drug', 'substance' => 'Penicilina', 'severity' => 'mild', 'source' => 'owner'])->assertForbidden();

    $this->actingAs(personaConRol($clinica, 'auditor@alfa.test', 'auditor'));
    $this->getJson("/api/v1/patients/{$paciente}/background")->assertOk();
    $this->postJson("/api/v1/patients/{$paciente}/history", ['kind' => 'other', 'title' => 'Intento', 'source' => 'owner'])->assertForbidden();
});

it('un registro de otra clínica o de otro paciente responde como si no existiera', function (): void {
    [$alfa, $pacienteAlfa] = clinicaConPaciente();
    [$zeta, $pacienteZeta] = clinicaConPaciente('20987654321', 'zeta');
    $vetZeta = personaConRol($zeta, 'vet@zeta.test', 'veterinarian');
    $this->actingAs($vetZeta);
    $ajena = $this->postJson("/api/v1/patients/{$pacienteZeta}/allergies", ['category' => 'drug', 'substance' => 'Alergia Zeta', 'severity' => 'mild', 'source' => 'owner'])->assertCreated()->json('data');

    $this->actingAs(personaConRol($alfa, 'vet@alfa.test', 'veterinarian'));
    $this->getJson("/api/v1/patients/{$pacienteZeta}/background")->assertNotFound();
    $this->postJson("/api/v1/patients/{$pacienteZeta}/history", ['kind' => 'other', 'title' => 'Intruso', 'source' => 'owner'])->assertNotFound();
    // La alergia de zeta tampoco se alcanza usando un paciente propio en la ruta.
    $this->putJson("/api/v1/patients/{$pacienteAlfa}/allergies/{$ajena['id']}", ['category' => 'drug', 'substance' => 'Intruso', 'severity' => 'mild', 'source' => 'owner', 'lock_version' => 0])->assertNotFound();
    $this->postJson("/api/v1/patients/{$pacienteAlfa}/allergies/{$ajena['id']}/confirm", ['lock_version' => 0])->assertNotFound();
    expect(DB::table('patient_allergies')->where('id', $ajena['id'])->value('substance'))->toBe('Alergia Zeta');
});

it('la bitácora registra el cambio sin copiar el texto clínico libre', function (): void {
    [$clinica, $paciente] = clinicaConPaciente();
    $this->actingAs(personaConRol($clinica, 'vet@alfa.test', 'veterinarian'));
    $this->postJson("/api/v1/patients/{$paciente}/history", ['kind' => 'medical', 'title' => 'Otitis', 'detail' => 'Texto clínico reservado XYZ', 'source' => 'owner'])->assertCreated();
    $this->postJson("/api/v1/patients/{$paciente}/allergies", ['category' => 'drug', 'substance' => 'Penicilina', 'severity' => 'mild', 'reaction' => 'Reacción reservada ABC', 'source' => 'owner'])->assertCreated();

    $registros = DB::table('audit_logs')->whereIn('auditable_type', ['App\\Modules\\Patients\\Models\\PatientHistoryItem', 'App\\Modules\\Patients\\Models\\PatientAllergy'])->get();
    expect($registros)->toHaveCount(2);
    expect($registros->toJson())->not->toContain('XYZ')->not->toContain('ABC');
});
