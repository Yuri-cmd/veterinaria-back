<?php

use App\Core\Tenancy\TenantContext;
use App\Modules\Clinical\Models\Diagnosis;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Staff\Models\Staff;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

/** Dos consultas del mismo paciente: una cerrada con diagnóstico y otra en curso, de otro tipo y de otro día. */
function pacienteConHistoria(mixed $test): array
{
    [$clinica, $paciente, $vet] = clinicaDeConsulta($test);
    $primera = $test->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente, 'reason' => 'Vómitos', 'kind' => 'general'])->assertCreated()->json('data.id');
    $test->postJson("/api/v1/clinical/encounters/{$primera}/diagnoses", ['diagnosis_id' => (string) Diagnosis::query()->where('name', 'Gastritis')->value('id'), 'type' => 'confirmed'])->assertCreated();
    $test->postJson("/api/v1/clinical/encounters/{$primera}/vitals", ['weight_kg' => 12.5, 'heart_rate' => 100])->assertCreated();
    $test->patchJson("/api/v1/clinical/encounters/{$primera}", consultaCompleta(0))->assertOk();
    $version = Encounter::query()->whereKey($primera)->value('lock_version');
    $test->postJson("/api/v1/clinical/encounters/{$primera}/close", ['lock_version' => $version, 'closing_summary' => 'Dieta blanda'])->assertOk();
    Encounter::query()->whereKey($primera)->update(['occurred_at' => now()->subDays(40)]);
    $segunda = $test->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente, 'reason' => 'Control', 'kind' => 'follow_up'])->assertCreated()->json('data.id');

    return [$clinica, $paciente, $vet, $primera, $segunda];
}

it('muestra la línea de tiempo del paciente, la más reciente primero, con sus diagnósticos', function (): void {
    [, $paciente, , $primera, $segunda] = pacienteConHistoria($this);

    $historia = $this->getJson("/api/v1/clinical/patients/{$paciente}/history")->assertOk()->json('data');

    expect($historia['total'])->toBe(2)
        ->and(collect($historia['encounters'])->pluck('id')->all())->toBe([$segunda, $primera])
        ->and($historia['encounters'][1]['diagnoses'][0]['name'])->toBe('Gastritis')
        ->and($historia['encounters'][1]['staff'])->toBe('Dra. Sofía Martínez')
        ->and($historia['patient']['id'])->toBe($paciente)
        ->and($historia['latest_vitals']['heart_rate'])->toBe(100)
        ->and($historia['weights'])->toHaveCount(1)
        ->and($historia['weights'][0]['weight_kg'])->toBe(12.5);
});

it('filtra por tipo, estado, fechas y diagnóstico (también por sinónimo)', function (): void {
    [, $paciente, , $primera, $segunda] = pacienteConHistoria($this);
    $ids = fn (string $query): array => collect($this->getJson("/api/v1/clinical/patients/{$paciente}/history?{$query}")->assertOk()->json('data.encounters'))->pluck('id')->all();

    expect($ids('kind=follow_up'))->toBe([$segunda])
        ->and($ids('status=closed'))->toBe([$primera])
        ->and($ids('diagnosis=gastritis'))->toBe([$primera])
        ->and($ids('from='.now()->subDays(7)->toDateString()))->toBe([$segunda])
        ->and($ids('to='.now()->subDays(30)->toDateString()))->toBe([$primera])
        ->and($ids('diagnosis=leptospirosis'))->toBe([]);
    $this->getJson("/api/v1/clinical/patients/{$paciente}/history?kind=inventado")->assertStatus(422);
    $this->getJson("/api/v1/clinical/patients/{$paciente}/history?from=2027-02-10&to=2027-02-01")->assertStatus(422);
});

it('consultar la historia queda en el registro de accesos y recepción no la ve', function (): void {
    [$clinica, $paciente] = pacienteConHistoria($this);
    $this->getJson("/api/v1/clinical/patients/{$paciente}/history")->assertOk();

    expect(DB::table('access_logs')->where('resource_type', 'patient_history')->where('resource_id', $paciente)->exists())->toBeTrue();
    $this->actingAs($clinica['recepcion']);
    $this->getJson("/api/v1/clinical/patients/{$paciente}/history")->assertForbidden();
});

it('aislamiento: otra clínica no ve la historia de un paciente ajeno', function (): void {
    [, $paciente] = pacienteConHistoria($this);
    $beta = clinicaConPaciente($this, '20100070970', 'beta')[0];
    $vetBeta = personaConRol($beta, 'vet@beta.test', 'veterinarian');
    $vetBeta->branchScopes()->attach($beta['branch']->id, ['organization_id' => $beta['organization']->id]);
    app(TenantContext::class)->runAs($beta['organization']->id, fn () => Staff::query()->create(['user_id' => $vetBeta->id, 'full_name' => 'Dr. Beta', 'document_type' => 'dni', 'document_number' => '46000001']));
    $this->actingAs($vetBeta);

    $this->getJson("/api/v1/clinical/patients/{$paciente}/history")->assertNotFound();
});
