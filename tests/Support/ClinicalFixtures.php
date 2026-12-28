<?php

use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Staff\Models\Staff;

/**
 * Clínica con un paciente admitido y un veterinario vinculado a su ficha de personal (quien atiende es identificable).
 *
 * @return array{0: array<string, mixed>, 1: string, 2: User, 3: string} clínica, paciente, veterinario y admisión
 */
function clinicaDeConsulta(mixed $test): array
{
    [$clinica, $paciente, , $vet] = clinicaDeAdmision($test);
    app(TenantContext::class)->runAs($clinica['organization']->id, fn () => Staff::query()->create([
        'user_id' => $vet->id, 'full_name' => 'Dra. Sofía Martínez', 'document_type' => 'dni', 'document_number' => '45678900',
    ]));
    $test->actingAs($clinica['recepcion']);
    $admision = $test->postJson('/api/v1/admission/admissions', ['patient_id' => $paciente, 'visit_reason' => 'Control general'])->assertCreated()->json('data.id');
    $test->actingAs($vet);

    return [$clinica, $paciente, $vet, $admision];
}

/**
 * Lo mínimo que exige el cierre: motivo, un dato de anamnesis, un ítem examinado y la evaluación.
 *
 * @return array<string, mixed>
 */
function consultaCompleta(int $version): array
{
    return [
        'lock_version' => $version, 'reason' => 'Vómitos desde ayer', 'an_symptoms' => 'Vomita tras comer',
        'exam' => ['general.attitude' => ['status' => 'normal'], 'system.digestive' => ['status' => 'abnormal', 'finding' => 'Abdomen sensible a la palpación']],
        'assessment' => 'Gastritis probable',
    ];
}
