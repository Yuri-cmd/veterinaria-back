<?php

use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

function reaccion(string $paciente, string $medicamento, array $extra = []): array
{
    return ['patient_id' => $paciente, 'medication_id' => $medicamento, 'severity' => 'severe', 'description' => 'Urticaria generalizada', 'occurred_on' => '2026-01-10', ...$extra];
}

it('avisa en las recetas siguientes hasta que la reacción se anula, sin llevar el relato a la bitácora', function (): void {
    [$clinica, $paciente, $vet] = clinicaDeConsulta($this);
    conPeso($clinica, $paciente, 10);
    conCredencial($clinica, $vet);
    $medicamento = medicamentoDe('Amoxicilina');
    $this->actingAs($vet);

    $id = $this->postJson('/api/v1/pharmacy/reactions', reaccion($paciente, $medicamento))->assertCreated()->json('data.id');
    $receta = ['patient_id' => $paciente, 'items' => [lineaDeAmoxicilina()]];
    expect(collect($this->postJson('/api/v1/pharmacy/prescriptions', $receta)->assertCreated()->json('data.warnings'))->pluck('code'))->toContain('previous_reaction');
    $this->getJson("/api/v1/pharmacy/dose-context?patient_id={$paciente}")->assertOk()->assertJsonPath("data.reactions.{$medicamento}", fn (string $texto): bool => str_contains($texto, 'grave'));
    $this->getJson("/api/v1/clinical/patients/{$paciente}/history")->assertOk()->assertJsonPath('data.adverse_reactions.0.description', 'Urticaria generalizada');

    $this->postJson("/api/v1/pharmacy/reactions/{$id}/void", ['reason' => 'Era de otro paciente'])->assertOk();
    $this->postJson("/api/v1/pharmacy/reactions/{$id}/void", ['reason' => 'Era de otro paciente'])->assertStatus(409);
    expect($this->getJson("/api/v1/pharmacy/dose-context?patient_id={$paciente}")->json('data.reactions'))->toBe([])
        ->and(DB::table('audit_logs')->get()->toJson())->not->toContain('Urticaria')->not->toContain('otro paciente');
});

it('puede registrarla también como alergia, sin duplicarla', function (): void {
    [, $paciente, $vet] = clinicaDeConsulta($this);
    $medicamento = medicamentoDe('Amoxicilina');
    $this->actingAs($vet);

    $this->postJson('/api/v1/pharmacy/reactions', reaccion($paciente, $medicamento, ['also_allergy' => true]))->assertCreated();
    $this->postJson('/api/v1/pharmacy/reactions', reaccion($paciente, $medicamento, ['also_allergy' => true]))->assertCreated();

    expect(DB::table('patient_allergies')->where('patient_id', $paciente)->where('substance', 'Amoxicilina')->count())->toBe(1);
});

it('recepción no registra reacciones y la fecha no puede ser futura', function (): void {
    [$clinica, $paciente, $vet] = clinicaDeConsulta($this);
    $medicamento = medicamentoDe('Amoxicilina');

    $this->actingAs($vet)->postJson('/api/v1/pharmacy/reactions', reaccion($paciente, $medicamento, ['occurred_on' => '2999-01-01']))->assertStatus(422);
    $this->actingAs(personaConRol($clinica, 'mostrador@alfa.test', 'receptionist'))->postJson('/api/v1/pharmacy/reactions', reaccion($paciente, $medicamento))->assertForbidden();
});
