<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

function hoyEnLima(int $dias = 0): string
{
    return now('America/Lima')->addDays($dias)->toDateString();
}

/**
 * Producto con protocolo (serie de 2 dosis cada 21 días y refuerzo anual) creado por dirección médica.
 *
 * @return array{0: array<string, mixed>, 1: string, 2: User, 3: string, 4: string}
 */
function clinicaConVacuna(mixed $test): array
{
    [$clinica, $paciente, $vet] = clinicaDeConsulta($test);
    $test->actingAs(personaConRol($clinica, 'director@alfa.test', 'medical_director'));
    $producto = (string) $test->postJson('/api/v1/preventive/products', ['name' => 'Vacuna de prueba', 'kind' => 'vaccine', 'species' => ['dog'], 'route' => 'sc'])->assertCreated()->json('data.id');
    $protocolo = (string) $test->postJson('/api/v1/preventive/protocols', [
        'product_id' => $producto, 'name' => 'Cachorro', 'species' => 'dog', 'series_doses' => 2, 'dose_interval_days' => 21, 'booster_interval_days' => 365,
    ])->assertCreated()->json('data.id');
    $test->actingAs($vet);

    return [$clinica, $paciente, $vet, $producto, $protocolo];
}

it('sugiere la siguiente dosis según el protocolo y nunca deja dos refuerzos pendientes', function (): void {
    [, $paciente, , $producto, $protocolo] = clinicaConVacuna($this);
    $datos = ['patient_id' => $paciente, 'product_id' => $producto, 'protocol_id' => $protocolo];

    $this->postJson('/api/v1/preventive/applications', [...$datos, 'applied_on' => hoyEnLima(-30), 'lot' => 'L-1'])
        ->assertCreated()->assertJsonPath('data.dose_number', 1)->assertJsonPath('data.route', 'sc');
    expect($this->getJson("/api/v1/preventive/patients/{$paciente}")->json('data.schedules.0'))
        ->toMatchArray(['due_on' => hoyEnLima(-9), 'confirmed' => false]);

    $this->postJson('/api/v1/preventive/applications', [...$datos, 'applied_on' => hoyEnLima()])->assertCreated()->assertJsonPath('data.dose_number', 2);
    $this->postJson('/api/v1/preventive/applications', [...$datos, 'applied_on' => hoyEnLima()])->assertStatus(409)->assertJsonPath('code', 'already_applied');

    $pendientes = $this->getJson("/api/v1/preventive/patients/{$paciente}")->json('data.schedules');
    expect($pendientes)->toHaveCount(1)->and($pendientes[0]['due_on'])->toBe(hoyEnLima(365));
});

it('un antecedente antiguo no mueve el calendario y anular devuelve el refuerzo anterior', function (): void {
    [, $paciente, , $producto, $protocolo] = clinicaConVacuna($this);
    $datos = ['patient_id' => $paciente, 'product_id' => $producto, 'protocol_id' => $protocolo];
    $this->postJson('/api/v1/preventive/applications', [...$datos, 'applied_on' => hoyEnLima(-10)])->assertCreated();
    $this->postJson('/api/v1/preventive/applications', [...$datos, 'applied_on' => hoyEnLima(-400), 'is_external' => true])->assertCreated()->assertJsonPath('data.professional', null);
    expect(DB::table('preventive_schedules')->where('status', 'pending')->value('due_on'))->toBe(hoyEnLima(11));

    $segunda = $this->postJson('/api/v1/preventive/applications', [...$datos, 'applied_on' => hoyEnLima()])->assertCreated()->json('data.id');
    $this->postJson("/api/v1/preventive/applications/{$segunda}/void", ['reason' => 'Se anotó en otro paciente'])->assertOk()->assertJsonPath('data.voided', true);

    expect(DB::table('preventive_schedules')->where('status', 'pending')->pluck('due_on')->all())->toBe([hoyEnLima(11)]);
});

it('rechaza lote vencido y especie no indicada', function (): void {
    [$clinica, $paciente, $vet, $producto] = clinicaConVacuna($this);
    $this->postJson('/api/v1/preventive/applications', ['patient_id' => $paciente, 'product_id' => $producto, 'applied_on' => hoyEnLima(), 'expires_on' => hoyEnLima(-1)])
        ->assertStatus(422)->assertJsonPath('code', 'lot_expired');

    $this->actingAs(personaConRol($clinica, 'otra.directora@alfa.test', 'medical_director'));
    $felina = $this->postJson('/api/v1/preventive/products', ['name' => 'Solo gatos', 'kind' => 'vaccine', 'species' => ['cat']])->assertCreated()->json('data.id');
    $this->actingAs($vet);
    $this->postJson('/api/v1/preventive/applications', ['patient_id' => $paciente, 'product_id' => $felina, 'applied_on' => hoyEnLima()])
        ->assertStatus(422)->assertJsonPath('code', 'wrong_species');
});

it('tras una reacción exige confirmar antes de volver a aplicar, y el relato no llega a la bitácora', function (): void {
    [, $paciente, , $producto] = clinicaConVacuna($this);
    $primera = $this->postJson('/api/v1/preventive/applications', ['patient_id' => $paciente, 'product_id' => $producto, 'applied_on' => hoyEnLima(-30)])->assertCreated()->json('data.id');
    $this->postJson("/api/v1/preventive/applications/{$primera}/reactions", ['severity' => 'moderate', 'description' => 'Hinchazón del hocico', 'occurred_on' => hoyEnLima(-30)])->assertCreated();

    $nueva = ['patient_id' => $paciente, 'product_id' => $producto, 'applied_on' => hoyEnLima()];
    $this->postJson('/api/v1/preventive/applications', $nueva)->assertStatus(409)->assertJsonPath('code', 'previous_reaction');
    $this->postJson('/api/v1/preventive/applications', [...$nueva, 'acknowledge_reaction' => true])->assertCreated();
    expect(DB::table('audit_logs')->get()->toJson())->not->toContain('hocico');
});

it('recepción ve a quién llamar, confirma o reprograma con motivo, pero no aplica', function (): void {
    [$clinica, $paciente, , $producto, $protocolo] = clinicaConVacuna($this);
    $this->postJson('/api/v1/preventive/applications', ['patient_id' => $paciente, 'product_id' => $producto, 'protocol_id' => $protocolo, 'applied_on' => hoyEnLima(-30)])->assertCreated();
    $this->actingAs(personaConRol($clinica, 'llamadas@alfa.test', 'receptionist'));

    $lista = $this->getJson('/api/v1/preventive/due')->assertOk()->json('data');
    expect($lista)->toHaveCount(1)->and($lista[0]['overdue'])->toBeTrue()->and($lista[0]['owner']['name'])->not->toBeEmpty();
    $id = $lista[0]['id'];
    $this->postJson("/api/v1/preventive/schedules/{$id}/confirm", ['due_on' => hoyEnLima(3)])->assertStatus(422)->assertJsonPath('code', 'reason_required');
    $this->postJson("/api/v1/preventive/schedules/{$id}/confirm", ['due_on' => hoyEnLima(3), 'reason' => 'El tutor viaja'])->assertOk()->assertJsonPath('data.confirmed', true);
    $this->postJson('/api/v1/preventive/applications', ['patient_id' => $paciente, 'product_id' => $producto, 'applied_on' => hoyEnLima()])->assertForbidden();
});

it('a un paciente fallecido no se le programa ni se le llama', function (): void {
    [, $paciente, , $producto, $protocolo] = clinicaConVacuna($this);
    $datos = ['patient_id' => $paciente, 'product_id' => $producto, 'protocol_id' => $protocolo];
    $this->postJson('/api/v1/preventive/applications', [...$datos, 'applied_on' => hoyEnLima(-30)])->assertCreated();
    DB::table('patients')->where('id', $paciente)->update(['status' => 'deceased']);

    expect($this->getJson('/api/v1/preventive/due')->assertOk()->json('data'))->toBe([]);
    $this->postJson('/api/v1/preventive/applications', [...$datos, 'applied_on' => hoyEnLima()])->assertStatus(409)->assertJsonPath('code', 'patient_deceased');
});

it('entrega el carné en PDF y registra la descarga', function (): void {
    [, $paciente, , $producto] = clinicaConVacuna($this);
    $this->postJson('/api/v1/preventive/applications', ['patient_id' => $paciente, 'product_id' => $producto, 'applied_on' => hoyEnLima()])->assertCreated();

    $respuesta = $this->get("/api/v1/preventive/patients/{$paciente}/card")->assertOk()->assertHeader('Content-Type', 'application/pdf');

    expect($respuesta->getContent())->toStartWith('%PDF-')
        ->and(DB::table('access_logs')->where('action', 'download')->where('resource_id', $paciente)->count())->toBe(1);
});

it('una clínica no ve ni usa lo de otra', function (): void {
    [, $paciente, , $producto, $protocolo] = clinicaConVacuna($this);
    $this->postJson('/api/v1/preventive/applications', ['patient_id' => $paciente, 'product_id' => $producto, 'protocol_id' => $protocolo, 'applied_on' => hoyEnLima(-30)])->assertCreated();
    $otra = clinicaConPaciente($this, '20100070970', 'beta')[0];
    $this->actingAs(personaConRol($otra, 'director@beta.test', 'medical_director'));

    expect($this->getJson('/api/v1/preventive/products')->assertOk()->json('data'))->toBe([])
        ->and($this->getJson('/api/v1/preventive/due')->assertOk()->json('data'))->toBe([]);
    $this->postJson('/api/v1/preventive/applications', ['patient_id' => $paciente, 'product_id' => $producto, 'applied_on' => hoyEnLima()])->assertNotFound();
    $this->postJson('/api/v1/preventive/protocols', ['product_id' => $producto, 'name' => 'Ajeno', 'species' => 'dog', 'series_doses' => 1])->assertNotFound();
});
