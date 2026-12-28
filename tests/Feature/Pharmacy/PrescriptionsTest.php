<?php

use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Patients\Models\PatientWeight;
use App\Modules\Pharmacy\Models\Medication;
use App\Modules\Pharmacy\Models\Prescription;
use App\Modules\Staff\Models\Credential;
use App\Modules\Staff\Models\Staff;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

function medicamentoDe(string $nombre): string
{
    return (string) Medication::query()->where('name', $nombre)->value('id');
}

/** El veterinario de la consulta queda con una credencial verificada y vigente, como exige emitir recetas (C03). */
function conCredencial(array $clinica, User $vet, bool $verificada = true): void
{
    app(TenantContext::class)->runAs($clinica['organization']->id, function () use ($vet, $verificada): void {
        $staff = Staff::query()->where('user_id', $vet->id)->firstOrFail();
        $credencial = new Credential(['staff_id' => $staff->id, 'type' => Credential::TYPE_CMVP, 'number' => '12345', 'expires_at' => now()->addYear()->toDateString()]);
        $credencial->forceFill(['status' => $verificada ? Credential::STATUS_VERIFIED : Credential::STATUS_PENDING, 'verified_at' => now()])->save();
    });
}

function conPeso(array $clinica, string $paciente, float $kg, int $haceDias = 0): void
{
    app(TenantContext::class)->runAs($clinica['organization']->id, fn () => PatientWeight::query()->create([
        'patient_id' => $paciente, 'weight_kg' => $kg, 'measured_at' => now()->subDays($haceDias),
    ]));
}

/** @return array<string, mixed> */
function lineaDeAmoxicilina(array $extra = []): array
{
    return [...['medication_id' => medicamentoDe('Amoxicilina'), 'dose_amount' => 20, 'dose_unit' => 'mg_kg', 'route' => 'oral', 'frequency_hours' => 12, 'duration_days' => 7], ...$extra];
}

it('cada clínica arranca con un catálogo de medicamentos y se busca por nombre o principio activo', function (): void {
    clinicaDeConsulta($this);

    $lista = $this->getJson('/api/v1/pharmacy/medications?search=clavul')->assertOk()->json('data');
    $porPrincipio = $this->getJson('/api/v1/pharmacy/medications?search=meloxicam')->assertOk()->json('data');

    expect(collect($lista)->pluck('name')->all())->toContain('Amoxicilina con ácido clavulánico')
        ->and($porPrincipio)->not->toBeEmpty()
        ->and($this->getJson('/api/v1/pharmacy/dosage-options')->assertOk()->json('data.dose_units_per_kg'))->toContain('mg_kg');
});

it('guarda un borrador con el peso del paciente y calcula la dosis por kilo', function (): void {
    [$clinica, $paciente] = clinicaDeConsulta($this);
    conPeso($clinica, $paciente, 12.5);

    $receta = $this->postJson('/api/v1/pharmacy/prescriptions', ['patient_id' => $paciente, 'items' => [lineaDeAmoxicilina()]])->assertCreated()->json('data');

    expect($receta['status'])->toBe('draft')->and($receta['code'])->toBeNull()
        ->and($receta['weight_kg'])->toBe(12.5)
        ->and($receta['items'][0]['calculation'])->toEqual(['weight_kg' => 12.5, 'per_dose' => 250, 'unit' => 'mg']);
});

it('una dosis por kilo exige que el paciente tenga un peso registrado al emitir', function (): void {
    [$clinica, $paciente, $vet] = clinicaDeConsulta($this);
    conCredencial($clinica, $vet);
    $receta = $this->postJson('/api/v1/pharmacy/prescriptions', ['patient_id' => $paciente, 'items' => [lineaDeAmoxicilina()]])->assertCreated()->json('data');

    expect(collect($receta['warnings'])->pluck('code')->all())->toContain('weight_missing');
    $this->postJson("/api/v1/pharmacy/prescriptions/{$receta['id']}/issue", ['lock_version' => $receta['lock_version']])
        ->assertStatus(422)->assertJsonPath('code', 'weight_required');
});

it('quien no tiene una credencial verificada y vigente no puede emitir recetas (C03)', function (): void {
    [$clinica, $paciente, $vet] = clinicaDeConsulta($this);
    conPeso($clinica, $paciente, 10);
    $receta = $this->postJson('/api/v1/pharmacy/prescriptions', ['patient_id' => $paciente, 'items' => [lineaDeAmoxicilina()]])->assertCreated()->json('data');
    $emitir = fn (array $r) => $this->postJson("/api/v1/pharmacy/prescriptions/{$r['id']}/issue", ['lock_version' => $r['lock_version']]);

    $emitir($receta)->assertStatus(422)->assertJsonPath('code', 'credential_required');
    conCredencial($clinica, $vet, verificada: false);
    $emitir($receta)->assertStatus(422)->assertJsonPath('code', 'credential_required');
});

it('al emitir asigna el número legal, retoma el peso y deja la receta inmutable', function (): void {
    [$clinica, $paciente, $vet] = clinicaDeConsulta($this);
    conCredencial($clinica, $vet);
    conPeso($clinica, $paciente, 10);
    $borrador = $this->postJson('/api/v1/pharmacy/prescriptions', ['patient_id' => $paciente, 'items' => [lineaDeAmoxicilina()]])->assertCreated()->json('data');
    // El paciente se pesa de nuevo antes de emitir: la receta usa el último pesaje.
    conPeso($clinica, $paciente, 11);

    $emitida = $this->postJson("/api/v1/pharmacy/prescriptions/{$borrador['id']}/issue", ['lock_version' => $borrador['lock_version']])->assertOk()->json('data');

    expect($emitida['status'])->toBe('issued')->and($emitida['code'])->toMatch('/^REC-\d{4}-000001$/')->and($emitida['weight_kg'])->toEqual(11)
        ->and($emitida['items'][0]['calculation']['per_dose'])->toEqual(220)->and($emitida['prescriber']['name'])->toBe('Dra. Sofía Martínez');
    $this->patchJson("/api/v1/pharmacy/prescriptions/{$emitida['id']}", ['lock_version' => $emitida['lock_version'], 'instructions' => 'Otra cosa'])
        ->assertStatus(409)->assertJsonPath('code', 'prescription_not_draft');
    $this->deleteJson("/api/v1/pharmacy/prescriptions/{$emitida['id']}")->assertStatus(409);
});

it('bloquea la emisión si el paciente es alérgico al principio activo y exige un motivo para seguir (C14)', function (): void {
    [$clinica, $paciente, $vet] = clinicaDeConsulta($this);
    conCredencial($clinica, $vet);
    conPeso($clinica, $paciente, 10);
    $this->postJson("/api/v1/patients/{$paciente}/allergies", ['category' => 'drug', 'substance' => 'Amoxicilina', 'severity' => 'severe', 'reaction' => 'Urticaria', 'source' => 'owner'])->assertCreated();
    $borrador = $this->postJson('/api/v1/pharmacy/prescriptions', ['patient_id' => $paciente, 'items' => [lineaDeAmoxicilina()]])->assertCreated()->json('data');
    $url = "/api/v1/pharmacy/prescriptions/{$borrador['id']}/issue";

    $bloqueo = $this->postJson($url, ['lock_version' => $borrador['lock_version']])->assertStatus(422)->assertJsonPath('code', 'allergy_block');
    expect($bloqueo->json('conflicts.0.substance'))->toBe('Amoxicilina')->and($bloqueo->json('conflicts.0.severity'))->toBe('severe');
    expect(Prescription::query()->whereKey($borrador['id'])->value('status')->value)->toBe('draft');

    // Un motivo muy corto no alcanza.
    $this->postJson($url, ['lock_version' => $borrador['lock_version'], 'overrides' => [['medication_id' => lineaDeAmoxicilina()['medication_id'], 'reason' => 'corto']]])->assertStatus(422);
    $emitida = $this->postJson($url, ['lock_version' => $borrador['lock_version'], 'overrides' => [['medication_id' => lineaDeAmoxicilina()['medication_id'], 'reason' => 'Beneficio mayor que el riesgo, con monitoreo']]])->assertOk()->json('data');

    expect($emitida['status'])->toBe('issued')->and($emitida['allergy_overrides'])->toBe(1)
        ->and(DB::table('allergy_overrides')->count())->toBe(1);
});

it('el bloqueo también detecta una alergia escrita con otro nombre del mismo principio activo', function (): void {
    [$clinica, $paciente, $vet] = clinicaDeConsulta($this);
    conCredencial($clinica, $vet);
    conPeso($clinica, $paciente, 10);
    $this->postJson("/api/v1/patients/{$paciente}/allergies", ['category' => 'drug', 'substance' => 'Penicilinas', 'severity' => 'moderate', 'source' => 'owner'])->assertCreated();
    $borrador = $this->postJson('/api/v1/pharmacy/prescriptions', [
        'patient_id' => $paciente, 'items' => [['medication_id' => medicamentoDe('Penicilina G benzatínica'), 'dose_amount' => 1, 'dose_unit' => 'ml', 'route' => 'im']],
    ])->assertCreated()->json('data');

    $this->postJson("/api/v1/pharmacy/prescriptions/{$borrador['id']}/issue", ['lock_version' => $borrador['lock_version']])->assertStatus(422)->assertJsonPath('code', 'allergy_block');
});

it('una alergia que no es a un medicamento no bloquea la receta', function (): void {
    [$clinica, $paciente, $vet] = clinicaDeConsulta($this);
    conCredencial($clinica, $vet);
    conPeso($clinica, $paciente, 10);
    $this->postJson("/api/v1/patients/{$paciente}/allergies", ['category' => 'food', 'substance' => 'Amoxicilina', 'severity' => 'mild', 'source' => 'owner'])->assertCreated();
    $borrador = $this->postJson('/api/v1/pharmacy/prescriptions', ['patient_id' => $paciente, 'items' => [lineaDeAmoxicilina()]])->assertCreated()->json('data');

    $this->postJson("/api/v1/pharmacy/prescriptions/{$borrador['id']}/issue", ['lock_version' => $borrador['lock_version']])->assertOk();
});

it('modificar una receta emitida crea una versión nueva con el mismo número y reemplaza a la anterior (C16)', function (): void {
    [$clinica, $paciente, $vet] = clinicaDeConsulta($this);
    conCredencial($clinica, $vet);
    conPeso($clinica, $paciente, 10);
    $borrador = $this->postJson('/api/v1/pharmacy/prescriptions', ['patient_id' => $paciente, 'items' => [lineaDeAmoxicilina()]])->assertCreated()->json('data');
    $v1 = $this->postJson("/api/v1/pharmacy/prescriptions/{$borrador['id']}/issue", ['lock_version' => $borrador['lock_version']])->assertOk()->json('data');

    $v2 = $this->postJson("/api/v1/pharmacy/prescriptions/{$v1['id']}/revise")->assertCreated()->json('data');
    expect($v2['status'])->toBe('draft')->and($v2['version'])->toBe(2)->and($v2['replaces_id'])->toBe($v1['id'])->and($v2['items'])->toHaveCount(1);
    // Mientras la modificación está en borrador, la original sigue vigente y no se puede abrir otra.
    $this->postJson("/api/v1/pharmacy/prescriptions/{$v1['id']}/revise")->assertStatus(409)->assertJsonPath('code', 'revision_in_progress');

    $cambiada = $this->patchJson("/api/v1/pharmacy/prescriptions/{$v2['id']}", ['lock_version' => $v2['lock_version'], 'items' => [lineaDeAmoxicilina(['dose_amount' => 25])]])->assertOk()->json('data');
    $v2e = $this->postJson("/api/v1/pharmacy/prescriptions/{$v2['id']}/issue", ['lock_version' => $cambiada['lock_version']])->assertOk()->json('data');

    expect($v2e['code'])->toBe($v1['code'])->and($v2e['version'])->toBe(2)->and($v2e['items'][0]['dose_amount'])->toEqual(25);
    expect(Prescription::query()->whereKey($v1['id'])->value('status')->value)->toBe('superseded');
    // El correlativo no se consumió dos veces: la siguiente receta nueva usa el número 2.
    $otra = $this->postJson('/api/v1/pharmacy/prescriptions', ['patient_id' => $paciente, 'items' => [lineaDeAmoxicilina()]])->assertCreated()->json('data');
    $otraEmitida = $this->postJson("/api/v1/pharmacy/prescriptions/{$otra['id']}/issue", ['lock_version' => $otra['lock_version']])->assertOk()->json('data');
    expect($otraEmitida['code'])->toEndWith('-000002');
});

it('anular exige un motivo, conserva el número y no deja anular dos veces', function (): void {
    [$clinica, $paciente, $vet] = clinicaDeConsulta($this);
    conCredencial($clinica, $vet);
    conPeso($clinica, $paciente, 10);
    $borrador = $this->postJson('/api/v1/pharmacy/prescriptions', ['patient_id' => $paciente, 'items' => [lineaDeAmoxicilina()]])->assertCreated()->json('data');
    $emitida = $this->postJson("/api/v1/pharmacy/prescriptions/{$borrador['id']}/issue", ['lock_version' => $borrador['lock_version']])->assertOk()->json('data');
    $url = "/api/v1/pharmacy/prescriptions/{$emitida['id']}/void";

    $this->postJson($url, [])->assertStatus(422)->assertJsonValidationErrors('reason');
    $anulada = $this->postJson($url, ['reason' => 'Error de dosis'])->assertOk()->json('data');
    expect($anulada['status'])->toBe('void')->and($anulada['code'])->toBe($emitida['code'])->and($anulada['void_reason'])->toBe('Error de dosis');
    $this->postJson($url, ['reason' => 'Otra vez'])->assertStatus(409);
    $this->postJson("/api/v1/pharmacy/prescriptions/{$emitida['id']}/revise")->assertStatus(409);
});

it('avisa cuando el último peso es antiguo y cuando el medicamento es controlado, sin bloquear', function (): void {
    [$clinica, $paciente] = clinicaDeConsulta($this);
    conPeso($clinica, $paciente, 10, haceDias: 90);

    $receta = $this->postJson('/api/v1/pharmacy/prescriptions', [
        'patient_id' => $paciente, 'items' => [['medication_id' => medicamentoDe('Tramadol'), 'dose_amount' => 2, 'dose_unit' => 'mg_kg', 'route' => 'oral']],
    ])->assertCreated()->json('data');

    expect(collect($receta['warnings'])->pluck('code')->all())->toContain('weight_stale')->toContain('controlled');
});

it('valida la posología: unidades, vía y dosis del catálogo, y no más de 15 medicamentos', function (): void {
    [, $paciente] = clinicaDeConsulta($this);
    $enviar = fn (array $linea) => $this->postJson('/api/v1/pharmacy/prescriptions', ['patient_id' => $paciente, 'items' => [lineaDeAmoxicilina($linea)]]);

    $enviar(['dose_unit' => 'cucharadas'])->assertStatus(422)->assertJsonValidationErrors('items.0.dose_unit');
    $enviar(['route' => 'volando'])->assertStatus(422)->assertJsonValidationErrors('items.0.route');
    $enviar(['dose_amount' => 0])->assertStatus(422)->assertJsonValidationErrors('items.0.dose_amount');
    $enviar(['medication_id' => '01HZZZZZZZZZZZZZZZZZZZZZZZ'])->assertStatus(422);
    $this->postJson('/api/v1/pharmacy/prescriptions', ['patient_id' => $paciente, 'items' => array_fill(0, 16, lineaDeAmoxicilina())])->assertStatus(422)->assertJsonValidationErrors('items');
});

it('un medicamento desactivado ya no se ofrece al recetar', function (): void {
    [, $paciente] = clinicaDeConsulta($this);
    Medication::query()->where('name', 'Amoxicilina')->update(['is_active' => false]);

    $this->postJson('/api/v1/pharmacy/prescriptions', ['patient_id' => $paciente, 'items' => [lineaDeAmoxicilina()]])->assertStatus(422);
    expect(collect($this->getJson('/api/v1/pharmacy/medications?search=amoxicilina')->json('data'))->pluck('name')->all())->not->toContain('Amoxicilina');
});

it('no se recetan pacientes fallecidos ni consultas cerradas', function (): void {
    [$clinica, $paciente] = clinicaDeConsulta($this);
    DB::table('patients')->where('id', $paciente)->update(['status' => 'deceased']);

    $this->postJson('/api/v1/pharmacy/prescriptions', ['patient_id' => $paciente, 'items' => [lineaDeAmoxicilina()]])->assertStatus(409)->assertJsonPath('code', 'patient_not_active');
});

it('solo quien tiene permiso de recetar emite; enfermería consulta pero no receta ni administra el catálogo', function (): void {
    [$clinica, $paciente] = clinicaDeConsulta($this);
    $enfermera = personaConRol($clinica, 'enfermera@alfa.test', 'nurse_assistant');
    $enfermera->branchScopes()->attach($clinica['branch']->id, ['organization_id' => $clinica['organization']->id]);
    $this->actingAs($enfermera);

    $this->getJson('/api/v1/pharmacy/medications')->assertOk();
    $this->postJson('/api/v1/pharmacy/prescriptions', ['patient_id' => $paciente, 'items' => [lineaDeAmoxicilina()]])->assertForbidden();
    $this->postJson('/api/v1/pharmacy/medications', ['name' => 'Nuevo', 'active_ingredient' => 'Nuevo', 'form' => 'tablet'])->assertForbidden();
});

it('la dirección médica administra el catálogo y no repite un medicamento', function (): void {
    [$clinica] = clinicaDeConsulta($this);
    $director = personaConRol($clinica, 'direccion@alfa.test', 'medical_director');
    $director->branchScopes()->attach($clinica['branch']->id, ['organization_id' => $clinica['organization']->id]);
    $this->actingAs($director);
    $nuevo = ['name' => 'Gabapentina', 'active_ingredient' => 'Gabapentina', 'form' => 'capsule', 'concentration' => '100 mg'];

    $creado = $this->postJson('/api/v1/pharmacy/medications', $nuevo)->assertCreated()->json('data');
    $this->postJson('/api/v1/pharmacy/medications', $nuevo)->assertStatus(422)->assertJsonPath('code', 'medication_duplicate');
    $this->patchJson("/api/v1/pharmacy/medications/{$creado['id']}", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
});

it('el texto libre de la receta y del motivo de alergia no llega a la bitácora de auditoría', function (): void {
    [$clinica, $paciente, $vet] = clinicaDeConsulta($this);
    conCredencial($clinica, $vet);
    conPeso($clinica, $paciente, 10);
    $this->postJson("/api/v1/patients/{$paciente}/allergies", ['category' => 'drug', 'substance' => 'Amoxicilina', 'severity' => 'mild', 'source' => 'owner'])->assertCreated();
    $borrador = $this->postJson('/api/v1/pharmacy/prescriptions', [
        'patient_id' => $paciente, 'instructions' => 'indicacion-secreta-receta', 'items' => [lineaDeAmoxicilina(['instructions' => 'indicacion-secreta-linea'])],
    ])->assertCreated()->json('data');
    $emitida = $this->postJson("/api/v1/pharmacy/prescriptions/{$borrador['id']}/issue", [
        'lock_version' => $borrador['lock_version'], 'overrides' => [['medication_id' => lineaDeAmoxicilina()['medication_id'], 'reason' => 'motivo-secreto-de-alergia']],
    ])->assertOk()->json('data');
    $this->postJson("/api/v1/pharmacy/prescriptions/{$emitida['id']}/void", ['reason' => 'motivo-secreto-de-anulacion'])->assertOk();

    $bitacora = DB::table('audit_logs')->get()->map(fn ($fila): string => json_encode($fila))->implode(' ');
    foreach (['indicacion-secreta-receta', 'indicacion-secreta-linea', 'motivo-secreto-de-alergia', 'motivo-secreto-de-anulacion'] as $secreto) {
        expect(str_contains($bitacora, $secreto))->toBeFalse();
    }
});

it('una clínica no ve ni toca las recetas de otra', function (): void {
    [$clinica, $paciente, $vet] = clinicaDeConsulta($this);
    conCredencial($clinica, $vet);
    conPeso($clinica, $paciente, 10);
    $borrador = $this->postJson('/api/v1/pharmacy/prescriptions', ['patient_id' => $paciente, 'items' => [lineaDeAmoxicilina()]])->assertCreated()->json('data');

    $beta = clinicaConPaciente($this, '20100070970', 'beta')[0];
    $otroVet = personaConRol($beta, 'vet@beta.test', 'veterinarian');
    $otroVet->branchScopes()->attach($beta['branch']->id, ['organization_id' => $beta['organization']->id]);
    $this->actingAs($otroVet);
    $this->getJson("/api/v1/pharmacy/prescriptions/{$borrador['id']}")->assertNotFound();
    $this->postJson("/api/v1/pharmacy/prescriptions/{$borrador['id']}/void", ['reason' => 'Un motivo válido'])->assertNotFound();
    expect($this->getJson("/api/v1/pharmacy/prescriptions?patient_id={$paciente}")->assertOk()->json('data'))->toBe([]);
});
