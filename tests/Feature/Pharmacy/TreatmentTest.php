<?php

use App\Modules\Pharmacy\Models\MedicationAdministration;
use App\Modules\Pharmacy\Models\MedicationDispensation;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

it('emitir una receta no crea entregas ni administraciones (C04)', function (): void {
    [, , , $receta] = recetaEmitida($this);

    expect(DB::table('medication_dispensations')->count())->toBe(0)->and(DB::table('medication_administrations')->count())->toBe(0);
    $historial = $this->getJson("/api/v1/pharmacy/prescriptions/{$receta['id']}/treatment")->assertOk()->json('data');
    expect($historial)->toBe(['dispensations' => [], 'administrations' => []]);
});

it('entregar un medicamento no lo marca como administrado y registra quién y cuándo', function (): void {
    [, , , $receta] = recetaEmitida($this);
    $linea = $receta['items'][0]['id'];

    $historial = $this->postJson("/api/v1/pharmacy/prescriptions/{$receta['id']}/dispensations", ['prescription_item_id' => $linea, 'quantity' => 14, 'quantity_unit' => 'tablet', 'note' => 'Frasco completo'])
        ->assertCreated()->json('data');

    expect($historial['dispensations'])->toHaveCount(1)->and($historial['dispensations'][0]['quantity'])->toEqual(14)->and($historial['dispensations'][0]['by'])->not->toBeNull()
        ->and($historial['administrations'])->toBe([]);
    expect(MedicationAdministration::query()->count())->toBe(0);
});

it('registra una toma administrada con su hora real, dosis y vía, y no es automática (C04)', function (): void {
    [, , , $receta] = recetaEmitida($this);
    $linea = $receta['items'][0]['id'];
    $hora = now()->subHour()->toIso8601String();

    $respuesta = $this->postJson("/api/v1/pharmacy/prescriptions/{$receta['id']}/administrations", [
        'prescription_item_id' => $linea, 'status' => 'given', 'administered_at' => $hora, 'dose_amount' => 200, 'dose_unit' => 'mg', 'route' => 'oral',
    ])->assertCreated();

    $toma = $respuesta->json('data.administrations.0');
    expect($toma['status'])->toBe('given')->and($toma['dose_amount'])->toEqual(200)->and($toma['route'])->toBe('oral')->and($toma['by'])->not->toBeNull()
        ->and($respuesta->json('warnings'))->toBe([]);
    expect(MedicationDispensation::query()->count())->toBe(0);
});

it('avisa sin bloquear cuando la dosis dada supera la recetada', function (): void {
    [, , , $receta] = recetaEmitida($this);

    $respuesta = $this->postJson("/api/v1/pharmacy/prescriptions/{$receta['id']}/administrations", [
        'prescription_item_id' => $receta['items'][0]['id'], 'status' => 'given', 'dose_amount' => 400, 'dose_unit' => 'mg',
    ])->assertCreated();

    expect(collect($respuesta->json('warnings'))->pluck('code')->all())->toBe(['dose_above_prescribed']);
});

it('una toma omitida o rechazada exige el motivo y no lleva dosis', function (): void {
    [, , , $receta] = recetaEmitida($this);
    $url = "/api/v1/pharmacy/prescriptions/{$receta['id']}/administrations";
    $linea = $receta['items'][0]['id'];

    $this->postJson($url, ['prescription_item_id' => $linea, 'status' => 'omitted'])->assertStatus(422)->assertJsonValidationErrors('reason');
    $this->postJson($url, ['prescription_item_id' => $linea, 'status' => 'given'])->assertStatus(422)->assertJsonValidationErrors(['dose_amount', 'dose_unit']);
    $rechazada = $this->postJson($url, ['prescription_item_id' => $linea, 'status' => 'refused', 'reason' => 'El tutor no logró dársela', 'dose_amount' => 5])->assertCreated()->json('data.administrations.0');

    expect($rechazada['status'])->toBe('refused')->and($rechazada['reason'])->toBe('El tutor no logró dársela')->and($rechazada['dose_amount'])->toBeNull();
});

it('no se registra en el futuro ni sobre un medicamento de otra receta', function (): void {
    [, , , $receta] = recetaEmitida($this);
    $url = "/api/v1/pharmacy/prescriptions/{$receta['id']}/administrations";
    $toma = ['status' => 'given', 'dose_amount' => 200, 'dose_unit' => 'mg'];

    $this->postJson($url, [...$toma, 'prescription_item_id' => $receta['items'][0]['id'], 'administered_at' => now()->addHours(2)->toIso8601String()])
        ->assertStatus(422)->assertJsonValidationErrors('administered_at');
    $this->postJson($url, [...$toma, 'prescription_item_id' => '01HZZZZZZZZZZZZZZZZZZZZZZZ'])->assertStatus(422)->assertJsonValidationErrors('prescription_item_id');
});

it('solo se registra sobre recetas emitidas y vigentes', function (): void {
    [$clinica, $paciente, , $receta] = recetaEmitida($this);
    $linea = $receta['items'][0]['id'];
    $borrador = $this->postJson('/api/v1/pharmacy/prescriptions', ['patient_id' => $paciente, 'items' => [lineaDeAmoxicilina()]])->assertCreated()->json('data');
    $toma = ['status' => 'given', 'dose_amount' => 200, 'dose_unit' => 'mg'];

    $this->postJson("/api/v1/pharmacy/prescriptions/{$borrador['id']}/administrations", [...$toma, 'prescription_item_id' => $borrador['items'][0]['id']])
        ->assertStatus(409)->assertJsonPath('code', 'prescription_not_active');
    $this->postJson("/api/v1/pharmacy/prescriptions/{$receta['id']}/void", ['reason' => 'Error de dosis'])->assertOk();
    $this->postJson("/api/v1/pharmacy/prescriptions/{$receta['id']}/administrations", [...$toma, 'prescription_item_id' => $linea])->assertStatus(409);
    $this->postJson("/api/v1/pharmacy/prescriptions/{$receta['id']}/dispensations", ['prescription_item_id' => $linea, 'quantity' => 1, 'quantity_unit' => 'tablet'])->assertStatus(409);
    expect($clinica)->not->toBeEmpty();
});

it('no se registran tomas a un paciente fallecido', function (): void {
    [, $paciente, , $receta] = recetaEmitida($this);
    DB::table('patients')->where('id', $paciente)->update(['status' => 'deceased']);

    $this->postJson("/api/v1/pharmacy/prescriptions/{$receta['id']}/administrations", ['prescription_item_id' => $receta['items'][0]['id'], 'status' => 'given', 'dose_amount' => 200, 'dose_unit' => 'mg'])
        ->assertStatus(409)->assertJsonPath('code', 'patient_not_active');
});

it('un error se anula con motivo y el registro original se conserva', function (): void {
    [, , , $receta] = recetaEmitida($this);
    $toma = $this->postJson("/api/v1/pharmacy/prescriptions/{$receta['id']}/administrations", ['prescription_item_id' => $receta['items'][0]['id'], 'status' => 'given', 'dose_amount' => 200, 'dose_unit' => 'mg'])
        ->assertCreated()->json('data.administrations.0');
    $url = "/api/v1/pharmacy/administrations/{$toma['id']}/void";

    $this->postJson($url, [])->assertStatus(422)->assertJsonValidationErrors('reason');
    $anulada = $this->postJson($url, ['reason' => 'Se registró en el paciente equivocado'])->assertOk()->json('data.administrations.0');
    expect($anulada['voided_at'])->not->toBeNull()->and($anulada['void_reason'])->toBe('Se registró en el paciente equivocado')->and($anulada['status'])->toBe('given');
    $this->postJson($url, ['reason' => 'Otra vez por favor'])->assertStatus(409)->assertJsonPath('code', 'administration_voided');
    expect(MedicationAdministration::query()->count())->toBe(1);
});

it('una entrega mal registrada se anula con motivo y queda a la vista', function (): void {
    [, , , $receta] = recetaEmitida($this);
    $entrega = $this->postJson("/api/v1/pharmacy/prescriptions/{$receta['id']}/dispensations", ['prescription_item_id' => $receta['items'][0]['id'], 'quantity' => 14, 'quantity_unit' => 'tablet'])
        ->assertCreated()->json('data.dispensations.0');
    $url = "/api/v1/pharmacy/dispensations/{$entrega['id']}/void";

    $this->postJson($url, [])->assertStatus(422)->assertJsonValidationErrors('reason');
    $anulada = $this->postJson($url, ['reason' => 'Se entregó a otro tutor'])->assertOk()->json('data.dispensations.0');
    expect($anulada['voided_at'])->not->toBeNull()->and($anulada['void_reason'])->toBe('Se entregó a otro tutor')->and($anulada['quantity'])->toEqual(14);
    $this->postJson($url, ['reason' => 'Otra vez por favor'])->assertStatus(409)->assertJsonPath('code', 'dispensation_voided');
    expect((string) json_encode(DB::table('audit_logs')->get()))->not->toContain('Se entregó a otro tutor');
});

it('enfermería registra entregas y tomas; recepción no ve nada clínico (C04)', function (): void {
    [$clinica, , , $receta] = recetaEmitida($this);
    $linea = $receta['items'][0]['id'];
    $enfermera = personaConRol($clinica, 'enfermera@alfa.test', 'nurse_assistant');
    $enfermera->branchScopes()->attach($clinica['branch']->id, ['organization_id' => $clinica['organization']->id]);
    $this->actingAs($enfermera);

    $this->postJson("/api/v1/pharmacy/prescriptions/{$receta['id']}/dispensations", ['prescription_item_id' => $linea, 'quantity' => 14, 'quantity_unit' => 'tablet'])->assertCreated();
    $this->postJson("/api/v1/pharmacy/prescriptions/{$receta['id']}/administrations", ['prescription_item_id' => $linea, 'status' => 'given', 'dose_amount' => 250, 'dose_unit' => 'mg'])->assertCreated();

    $this->actingAs($clinica['recepcion']);
    $this->getJson("/api/v1/pharmacy/prescriptions/{$receta['id']}/treatment")->assertForbidden();
    $this->postJson("/api/v1/pharmacy/prescriptions/{$receta['id']}/administrations", ['prescription_item_id' => $linea, 'status' => 'given', 'dose_amount' => 250, 'dose_unit' => 'mg'])->assertForbidden();
    $this->postJson("/api/v1/pharmacy/prescriptions/{$receta['id']}/dispensations", ['prescription_item_id' => $linea, 'quantity' => 1, 'quantity_unit' => 'tablet'])->assertForbidden();
});

it('el texto libre de las entregas y las tomas no llega a la bitácora de auditoría', function (): void {
    [, , , $receta] = recetaEmitida($this);
    $linea = $receta['items'][0]['id'];
    $this->postJson("/api/v1/pharmacy/prescriptions/{$receta['id']}/dispensations", ['prescription_item_id' => $linea, 'quantity' => 14, 'quantity_unit' => 'tablet', 'note' => 'nota-secreta-entrega'])->assertCreated();
    $this->postJson("/api/v1/pharmacy/prescriptions/{$receta['id']}/administrations", ['prescription_item_id' => $linea, 'status' => 'omitted', 'reason' => 'motivo-secreto-omision', 'note' => 'nota-secreta-toma'])->assertCreated();
    $toma = $this->postJson("/api/v1/pharmacy/prescriptions/{$receta['id']}/administrations", ['prescription_item_id' => $linea, 'status' => 'given', 'dose_amount' => 200, 'dose_unit' => 'mg'])->assertCreated()->json('data.administrations.0');
    $this->postJson("/api/v1/pharmacy/administrations/{$toma['id']}/void", ['reason' => 'motivo-secreto-anulacion'])->assertOk();

    $bitacora = DB::table('audit_logs')->get()->map(fn ($fila): string => json_encode($fila))->implode(' ');
    foreach (['nota-secreta-entrega', 'motivo-secreto-omision', 'nota-secreta-toma', 'motivo-secreto-anulacion'] as $secreto) {
        expect(str_contains($bitacora, $secreto))->toBeFalse();
    }
});

it('una clínica no ve ni registra sobre las recetas de otra', function (): void {
    [, , , $receta] = recetaEmitida($this);
    $beta = clinicaConPaciente($this, '20100070970', 'beta')[0];
    $otroVet = personaConRol($beta, 'vet@beta.test', 'veterinarian');
    $otroVet->branchScopes()->attach($beta['branch']->id, ['organization_id' => $beta['organization']->id]);
    $this->actingAs($otroVet);

    $this->getJson("/api/v1/pharmacy/prescriptions/{$receta['id']}/treatment")->assertNotFound();
    $this->postJson("/api/v1/pharmacy/prescriptions/{$receta['id']}/administrations", ['prescription_item_id' => $receta['items'][0]['id'], 'status' => 'given', 'dose_amount' => 200, 'dose_unit' => 'mg'])->assertNotFound();
    $this->postJson('/api/v1/pharmacy/administrations/01HZZZZZZZZZZZZZZZZZZZZZZZ/void', ['reason' => 'Un motivo válido'])->assertNotFound();
});
