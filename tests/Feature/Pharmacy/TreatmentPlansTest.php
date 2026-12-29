<?php

use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

function plan(string $paciente, array $extra = []): array
{
    return ['patient_id' => $paciente, 'title' => 'Reposo y antibiótico', 'instructions' => 'Sin saltos ni carreras', 'starts_on' => '2026-01-05', 'next_control_on' => '2026-01-12', ...$extra];
}

it('crea el plan, agenda su control y registra su historia sin llevar el texto a la bitácora', function (): void {
    [, $paciente, $vet] = clinicaDeConsulta($this);
    $this->actingAs($vet);

    $creado = $this->postJson('/api/v1/pharmacy/treatment-plans', plan($paciente))->assertCreated()
        ->assertJsonPath('data.status', 'in_progress')->json('data');
    $url = "/api/v1/pharmacy/treatment-plans/{$creado['id']}";
    expect(DB::table('tasks')->where('type', 'pharmacy.treatment_control')->where('subject_id', $creado['id'])->count())->toBe(1);

    $this->postJson("{$url}/follow-ups", ['adherence' => 'partial', 'note' => 'Olvidaron una toma'])->assertCreated();
    $this->postJson("{$url}/status", ['status' => 'suspended', 'lock_version' => 0])->assertStatus(422);
    $this->postJson("{$url}/status", ['status' => 'suspended', 'reason' => 'Presentó diarrea', 'lock_version' => 0])->assertOk();
    $this->postJson("{$url}/status", ['status' => 'in_progress', 'lock_version' => 0])->assertStatus(409);
    $this->postJson("{$url}/status", ['status' => 'in_progress', 'lock_version' => 1])->assertOk()->assertJsonPath('data.status_reason', null);
    $this->patchJson($url, ['title' => 'Reposo estricto', 'starts_on' => '2026-01-05', 'lock_version' => 2])->assertOk();
    $final = $this->postJson("{$url}/status", ['status' => 'finished', 'lock_version' => 3])->assertOk()->json('data');

    expect(array_column($final['events'], 'kind'))->toContain('created', 'follow_up', 'status', 'modified')
        ->and($final['transitions'])->toBe([])
        ->and(DB::table('audit_logs')->get()->toJson())->not->toContain('diarrea')->not->toContain('saltos')->not->toContain('Olvidaron')->not->toContain('estricto');
    $this->postJson("{$url}/follow-ups", ['note' => 'Ya terminó todo'])->assertStatus(409);
});

it('un plan que empieza más adelante queda pendiente y recepción no lo ve ni lo crea', function (): void {
    [$clinica, $paciente, $vet] = clinicaDeConsulta($this);
    $this->actingAs($vet)->postJson('/api/v1/pharmacy/treatment-plans', plan($paciente, ['starts_on' => '2999-01-01', 'next_control_on' => null]))
        ->assertCreated()->assertJsonPath('data.status', 'pending');
    $this->postJson('/api/v1/pharmacy/treatment-plans', plan($paciente, ['ends_on' => '2025-01-01']))->assertStatus(422);

    $this->actingAs(personaConRol($clinica, 'mostrador@alfa.test', 'receptionist'));
    $this->getJson("/api/v1/pharmacy/treatment-plans?patient_id={$paciente}")->assertForbidden();
    $this->postJson('/api/v1/pharmacy/treatment-plans', plan($paciente))->assertForbidden();
});
