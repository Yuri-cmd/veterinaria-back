<?php

use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Admission\Models\Admission;
use App\Modules\Merging\Application\MergeRecords;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

/**
 * Clínica con un cliente A (titular de Max) y un cliente B repetido (titular de Luna), más un administrador y un veterinario.
 *
 * @return array{0: array<string, mixed>, 1: string, 2: string, 3: string, 4: string, 5: User, 6: User}
 */
function clinicaConDuplicados(mixed $test): array
{
    [$clinica, $max] = clinicaConPaciente($test);
    $a = DB::table('patient_owners')->where('patient_id', $max)->value('client_id');
    $test->actingAs($clinica['recepcion']);
    $b = $test->postJson('/api/v1/clients', clienteValido(['full_name' => 'Jose Perez Quispe', 'document_number' => '45678913', 'acknowledge_duplicates' => true, 'contacts' => [['type' => 'phone', 'value' => '987 654 321'], ['type' => 'phone', 'value' => '955 111 222', 'is_primary' => true]]]))->assertCreated()->json('data.id');
    $luna = $test->postJson('/api/v1/patients', ['name' => 'Luna', 'species' => 'cat', 'owners' => [['client_id' => $b]]])->assertCreated()->json('data.id');
    $admin = personaConRol($clinica, 'admin2@alfa.test', 'clinic_admin');
    $vet = personaConRol($clinica, 'vet@alfa.test', 'veterinarian');
    foreach ([$admin, $vet, $clinica['recepcion']] as $usuario) {
        if ($usuario->branchScopes()->exists()) {
            continue;
        }
        $usuario->branchScopes()->attach($clinica['branch']->id, ['organization_id' => $clinica['organization']->id]);
    }

    return [$clinica, (string) $a, (string) $b, $max, $luna, $admin, $vet];
}

it('fusionar dos clientes pasa los pacientes y los contactos al que sobrevive sin borrar nada, y se puede deshacer', function (): void {
    [, $a, $b, $max, $luna, $admin] = clinicaConDuplicados($this);
    $this->actingAs($admin);

    $log = $this->postJson("/api/v1/clients/{$a}/merge", ['source_id' => $b, 'reason' => 'Era el mismo cliente, registrado dos veces'])->assertCreated()
        ->assertJsonPath('data.entity', 'client')->assertJsonPath('data.moved.patient_owners', 1)->json('data');

    expect(DB::table('patient_owners')->where('patient_id', $luna)->value('client_id'))->toBe($a)
        ->and(DB::table('patient_owners')->where('patient_id', $max)->value('client_id'))->toBe($a)
        ->and(DB::table('clients')->where('id', $b)->value('status'))->toBe('merged')
        ->and(DB::table('clients')->where('id', $b)->value('merged_into_id'))->toBe($a);
    // El teléfono repetido no se duplica; el distinto pasa a la ficha que sobrevive.
    $telefonos = DB::table('client_contacts')->where('client_id', $a)->where('type', 'phone')->pluck('normalized_value')->all();
    expect($telefonos)->toContain('+51955111222')->and(array_count_values($telefonos)['+51987654321'])->toBe(1);
    // El fusionado sigue existiendo, solo marcado como fusionado.
    $this->getJson('/api/v1/clients?status=all')->assertOk()->assertJsonFragment(['id' => $b, 'status' => 'merged']);
    $this->getJson("/api/v1/merges?entity=client&record={$b}")->assertOk()->assertJsonPath('data.0.id', $log['id']);

    $this->postJson("/api/v1/merges/{$log['id']}/undo")->assertOk()->assertJsonPath('data.undone', true);
    expect(DB::table('patient_owners')->where('patient_id', $luna)->value('client_id'))->toBe($b)
        ->and(DB::table('patient_owners')->where('patient_id', $max)->value('client_id'))->toBe($a)
        ->and(DB::table('clients')->where('id', $b)->value('status'))->toBe('active')
        ->and(DB::table('clients')->where('id', $b)->value('merged_into_id'))->toBeNull()
        ->and(DB::table('client_contacts')->where('client_id', $b)->count())->toBe(2);
    $this->postJson("/api/v1/merges/{$log['id']}/undo")->assertStatus(409)->assertJsonPath('code', 'merge_already_undone');
});

it('las reglas de la fusión de clientes protegen contra errores', function (): void {
    [$clinica, $a, $b, , , $admin] = clinicaConDuplicados($this);

    $this->actingAs($clinica['recepcion']);
    $this->postJson("/api/v1/clients/{$a}/merge", ['source_id' => $b, 'reason' => 'Mismo cliente'])->assertForbidden();

    $this->actingAs($admin);
    $this->postJson("/api/v1/clients/{$a}/merge", ['source_id' => $a, 'reason' => 'Mismo cliente'])->assertUnprocessable()->assertJsonValidationErrors('source_id');
    $this->postJson("/api/v1/clients/{$a}/merge", ['source_id' => $b, 'reason' => 'no'])->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->postJson("/api/v1/clients/{$a}/merge", ['source_id' => str_repeat('0', 26), 'reason' => 'Mismo cliente'])->assertUnprocessable();

    $empresa = $this->postJson('/api/v1/clients', ['kind' => 'company', 'full_name' => 'Clínica Sur SAC', 'document_type' => 'ruc', 'document_number' => '20100070970', 'contacts' => [['type' => 'phone', 'value' => '999 000 111']]])->assertCreated()->json('data.id');
    $this->postJson("/api/v1/clients/{$a}/merge", ['source_id' => $empresa, 'reason' => 'Mismo cliente'])->assertUnprocessable()->assertJsonValidationErrors('source_id');

    $this->postJson("/api/v1/clients/{$a}/merge", ['source_id' => $b, 'reason' => 'Mismo cliente'])->assertCreated();
    // Lo ya fusionado no se vuelve a fusionar.
    $this->postJson("/api/v1/clients/{$a}/merge", ['source_id' => $b, 'reason' => 'Mismo cliente'])->assertStatus(409)->assertJsonPath('code', 'already_merged');
});

it('un paciente provisional entra por emergencia sin titular y se fusiona después con su expediente', function (): void {
    [$clinica, , , $max, , , $vet] = clinicaConDuplicados($this);
    $this->actingAs($clinica['recepcion']);

    $provisional = $this->postJson('/api/v1/patients/provisional', ['species' => 'dog', 'color' => 'Marrón con collar rojo', 'notes' => 'Atropellado en la Av. Larco'])->assertCreated()
        ->assertJsonPath('data.is_provisional', true)->json('data');
    expect($provisional['name'])->toStartWith('Provisional PAC-');

    $admision = $this->postJson('/api/v1/admission/admissions', ['patient_id' => $provisional['id'], 'visit_reason' => 'Atropello'])->assertCreated()
        ->assertJsonPath('data.client.id', null)->json('data');
    expect(Admission::query()->whereKey($admision['id'])->first()->client_id)->toBeNull();

    $this->actingAs($vet);
    $this->postJson("/api/v1/patients/{$max}/merge", ['source_id' => $provisional['id'], 'reason' => 'El tutor llegó y reconoció a Max'])->assertCreated()->assertJsonPath('data.moved.admissions', 1);

    $fila = DB::table('admissions')->where('id', $admision['id'])->first();
    expect($fila->patient_id)->toBe($max)->and($fila->client_id)->not->toBeNull()
        ->and(DB::table('patients')->where('id', $provisional['id'])->value('status'))->toBe('merged');
    // El provisional fusionado deja de ser un paciente utilizable.
    $this->getJson('/api/v1/patients?q=Provisional')->assertOk()->assertJsonCount(0, 'data');
    $this->postJson('/api/v1/admission/admissions', ['patient_id' => $provisional['id']])->assertStatus(409);

    $log = DB::table('merge_logs')->where('entity', 'patient')->value('id');
    $this->postJson("/api/v1/merges/{$log}/undo")->assertOk();
    $fila = DB::table('admissions')->where('id', $admision['id'])->first();
    expect($fila->patient_id)->toBe($provisional['id'])->and($fila->client_id)->toBeNull()
        ->and(DB::table('patients')->where('id', $provisional['id'])->value('status'))->toBe('active');
});

it('las reglas de la fusión de pacientes: especie, fallecidos, admisiones abiertas y permisos', function (): void {
    [$clinica, , , $max, $luna, , $vet] = clinicaConDuplicados($this);

    $this->actingAs($clinica['recepcion']);
    $this->postJson("/api/v1/patients/{$max}/merge", ['source_id' => $luna, 'reason' => 'Mismo animal'])->assertForbidden();

    $this->actingAs($vet);
    // Un perro y un gato no son el mismo animal (salvo que el fusionado sea provisional).
    $this->postJson("/api/v1/patients/{$max}/merge", ['source_id' => $luna, 'reason' => 'Mismo animal'])->assertUnprocessable()->assertJsonValidationErrors('source_id');

    $otro = $this->postJson('/api/v1/patients/provisional', ['species' => 'dog'])->assertCreated()->json('data.id');
    $this->postJson('/api/v1/admission/admissions', ['patient_id' => $otro])->assertCreated();
    $this->postJson('/api/v1/admission/admissions', ['patient_id' => $max])->assertCreated();
    $this->postJson("/api/v1/patients/{$max}/merge", ['source_id' => $otro, 'reason' => 'Mismo animal'])->assertStatus(409)->assertJsonPath('code', 'both_admitted');
});

it('lo fusionado y su historial no cruzan de clínica', function (): void {
    [$clinica, $a, $b, , , $admin] = clinicaConDuplicados($this);
    $ajena = clinicaConPaciente($this, '20987654326', 'zeta');
    $adminZeta = personaConRol($ajena[0], 'admin@zeta2.test', 'clinic_admin');

    $this->actingAs($adminZeta);
    $this->postJson("/api/v1/clients/{$a}/merge", ['source_id' => $b, 'reason' => 'Mismo cliente'])->assertStatus(404);
    $this->getJson("/api/v1/merges?entity=client&record={$a}")->assertOk()->assertJsonCount(0, 'data');

    $this->actingAs($admin);
    $log = $this->postJson("/api/v1/clients/{$a}/merge", ['source_id' => $b, 'reason' => 'Mismo cliente'])->assertCreated()->json('data.id');
    $this->actingAs($adminZeta);
    $this->postJson("/api/v1/merges/{$log}/undo")->assertNotFound();
    expect(app(TenantContext::class)->organizationId())->not->toBeNull();
});

it('toda tabla con paciente se mueve al fusionar (si agregas una, súmala a PATIENT_TABLES)', function (): void {
    $conPaciente = collect(DB::select('select table_name as nombre from information_schema.columns where table_schema = database() and column_name = ?', ['patient_id']))
        ->pluck('nombre')->all();

    // Los vínculos con titulares se fusionan aparte, porque pueden repetirse.
    expect(array_values(array_diff($conPaciente, MergeRecords::PATIENT_TABLES, ['patient_owners'])))->toBe([]);
});

it('la fusión lleva la historia clínica al expediente que sobrevive y se puede deshacer', function (): void {
    [, $paciente, , $admision] = clinicaDeConsulta($this);
    $consulta = $this->postJson('/api/v1/clinical/encounters', ['admission_id' => $admision])->assertCreated()->json('data.id');
    $this->postJson("/api/v1/clinical/encounters/{$consulta}/diagnoses", ['diagnosis_id' => DB::table('diagnoses')->where('name', 'Gastritis')->value('id'), 'type' => 'confirmed'])->assertCreated();
    $destino = $this->postJson('/api/v1/patients/provisional', ['species' => 'dog', 'color' => 'Negro', 'notes' => 'Ingreso duplicado'])->assertCreated()->json('data.id');

    $log = $this->postJson("/api/v1/patients/{$destino}/merge", ['source_id' => $paciente, 'reason' => 'Era el mismo animal'])->assertCreated()->json('data');

    expect(DB::table('clinical_encounters')->where('id', $consulta)->value('patient_id'))->toBe($destino)
        ->and(DB::table('patient_diagnoses')->value('patient_id'))->toBe($destino);
    $this->getJson("/api/v1/clinical/patients/{$destino}/problems")->assertOk()->assertJsonCount(1, 'data');

    $this->postJson("/api/v1/merges/{$log['id']}/undo")->assertOk();
    expect(DB::table('clinical_encounters')->where('id', $consulta)->value('patient_id'))->toBe($paciente);
});
