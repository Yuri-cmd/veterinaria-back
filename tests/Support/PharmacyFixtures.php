<?php

use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Patients\Models\PatientWeight;
use App\Modules\Pharmacy\Models\Medication;
use App\Modules\Staff\Models\Credential;
use App\Modules\Staff\Models\Staff;

function medicamentoDe(string $nombre): string
{
    return (string) Medication::query()->where('name', $nombre)->value('id');
}

/**
 * El veterinario de la consulta queda con una credencial verificada y vigente, como exige emitir recetas (C03).
 *
 * @param  array<string, mixed>  $clinica
 */
function conCredencial(array $clinica, User $vet, bool $verificada = true): void
{
    app(TenantContext::class)->runAs($clinica['organization']->id, function () use ($vet, $verificada): void {
        $staff = Staff::query()->where('user_id', $vet->id)->firstOrFail();
        $credencial = new Credential(['staff_id' => $staff->id, 'type' => Credential::TYPE_CMVP, 'number' => '12345', 'expires_at' => now()->addYear()->toDateString()]);
        $credencial->forceFill(['status' => $verificada ? Credential::STATUS_VERIFIED : Credential::STATUS_PENDING, 'verified_at' => now()])->save();
    });
}

/** @param  array<string, mixed>  $clinica */
function conPeso(array $clinica, string $paciente, float $kg, int $haceDias = 0): void
{
    app(TenantContext::class)->runAs($clinica['organization']->id, fn () => PatientWeight::query()->create([
        'patient_id' => $paciente, 'weight_kg' => $kg, 'measured_at' => now()->subDays($haceDias),
    ]));
}

/**
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function lineaDeAmoxicilina(array $extra = []): array
{
    return [...['medication_id' => medicamentoDe('Amoxicilina'), 'dose_amount' => 20, 'dose_unit' => 'mg_kg', 'route' => 'oral', 'frequency_hours' => 12, 'duration_days' => 7], ...$extra];
}

/**
 * Receta emitida de amoxicilina para el paciente de una clínica de consulta, con el veterinario ya acreditado.
 *
 * @return array{0: array<string, mixed>, 1: string, 2: User, 3: array<string, mixed>} clínica, paciente, veterinario y receta emitida
 */
function recetaEmitida(mixed $test): array
{
    [$clinica, $paciente, $vet] = clinicaDeConsulta($test);
    conCredencial($clinica, $vet);
    conPeso($clinica, $paciente, 10);
    $borrador = $test->postJson('/api/v1/pharmacy/prescriptions', ['patient_id' => $paciente, 'items' => [lineaDeAmoxicilina()]])->assertCreated()->json('data');
    $emitida = $test->postJson("/api/v1/pharmacy/prescriptions/{$borrador['id']}/issue", ['lock_version' => $borrador['lock_version']])->assertOk()->json('data');

    return [$clinica, $paciente, $vet, $emitida];
}
