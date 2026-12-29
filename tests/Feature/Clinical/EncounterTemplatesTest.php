<?php

use App\Modules\Clinical\Models\Encounter;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

it('guarda plantillas con solo textos, sin repetir nombre ni llegar a la bitácora', function (): void {
    clinicaDeConsulta($this);

    $plantilla = $this->postJson('/api/v1/clinical/templates', ['name' => 'Gastritis leve', 'fields' => ['reason' => 'Vómitos', 'plan' => 'Dieta blanda 3 días', 'assessment' => '  ']])->assertCreated()->json('data');

    expect($plantilla['fields'])->toBe(['reason' => 'Vómitos', 'plan' => 'Dieta blanda 3 días'])->and($plantilla['can_remove'])->toBeTrue();
    $this->postJson('/api/v1/clinical/templates', ['name' => 'Gastritis leve', 'fields' => ['plan' => 'x']])->assertStatus(422);
    $this->postJson('/api/v1/clinical/templates', ['name' => 'Vacía', 'fields' => ['plan' => ' ']])->assertStatus(422);
    $this->postJson('/api/v1/clinical/templates', ['name' => 'Examen', 'fields' => ['exam' => 'normal']])->assertStatus(422);
    expect(DB::table('audit_logs')->get()->toJson())->not->toContain('Dieta blanda');

    $this->deleteJson("/api/v1/clinical/templates/{$plantilla['id']}")->assertNoContent();
    expect($this->getJson('/api/v1/clinical/templates')->json('data'))->toBe([]);
});

it('otra persona no quita una plantilla ajena', function (): void {
    [$clinica] = clinicaDeConsulta($this);
    $id = $this->postJson('/api/v1/clinical/templates', ['name' => 'Mía', 'fields' => ['plan' => 'Reposo']])->json('data.id');

    $this->actingAs(personaConRol($clinica, 'otra@alfa.test', 'veterinarian'));
    $this->deleteJson("/api/v1/clinical/templates/{$id}")->assertForbidden();
});

it('copia de la última consulta cerrada solo a los campos vacíos y deja señalado lo copiado', function (): void {
    [, $paciente] = clinicaDeConsulta($this);
    $primera = $this->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente, 'reason' => 'Vómitos'])->assertCreated()->json('data.id');
    $this->postJson("/api/v1/clinical/encounters/{$primera}/copy-previous", ['lock_version' => 0])->assertStatus(422)->assertJsonPath('code', 'no_previous_encounter');
    $this->patchJson("/api/v1/clinical/encounters/{$primera}", [...consultaCompleta(0), 'an_diet' => 'Croquetas', 'plan' => 'Dieta blanda'])->assertOk();
    $this->postJson("/api/v1/clinical/encounters/{$primera}/close", ['lock_version' => Encounter::query()->whereKey($primera)->value('lock_version'), 'closing_summary' => 'Alta con dieta'])->assertOk();

    $segunda = $this->postJson('/api/v1/clinical/encounters', ['patient_id' => $paciente, 'reason' => 'Control', 'kind' => 'follow_up'])->assertCreated()->json('data');
    $version = $this->patchJson("/api/v1/clinical/encounters/{$segunda['id']}", ['lock_version' => $segunda['lock_version'], 'an_diet' => 'Pollo'])->json('data.lock_version');
    $copiada = $this->postJson("/api/v1/clinical/encounters/{$segunda['id']}/copy-previous", ['lock_version' => $version])->assertOk()->json('data');

    expect($copiada['anamnesis']['an_diet'])->toBe('Pollo')
        ->and($copiada['plan'])->toBe('Dieta blanda')
        ->and($copiada['exam']['system.digestive']['status'])->toBe('not_evaluated')
        ->and($copiada['copied']['code'])->toStartWith('CON-')
        ->and($copiada['copied']['fields'])->toContain('plan', 'assessment', 'an_symptoms')->not->toContain('an_diet');

    $editada = $this->patchJson("/api/v1/clinical/encounters/{$segunda['id']}", ['lock_version' => $copiada['lock_version'], 'plan' => 'Alta'])->assertOk()->json('data');
    expect($editada['copied']['fields'])->not->toContain('plan')->toContain('assessment');
});
