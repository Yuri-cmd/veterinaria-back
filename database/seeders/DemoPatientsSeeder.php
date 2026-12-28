<?php

namespace Database\Seeders;

use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Clients\Application\Actions\SaveClient;
use App\Modules\Clients\Models\Client;
use App\Modules\Organization\Models\Organization;
use App\Modules\Patients\Application\Actions\SavePatient;
use App\Modules\Patients\Application\Actions\SavePatientAlert;
use App\Modules\Patients\Application\Actions\SavePatientBackground;
use App\Modules\Patients\Models\PatientWeight;
use App\Modules\Staff\Models\Credential;
use App\Modules\Staff\Models\Staff;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;

/**
 * Clientes y pacientes de ejemplo (con titular, peso, alergias, condiciones y alertas) para probar la ficha, el resumen
 * de emergencia y la etiqueta con QR. Solo en local y sin duplicar: se puede correr varias veces. Los DNI son ficticios
 * (prefijo 9000) y los nombres dicen "(ejemplo)".
 */
class DemoPatientsSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $organization = Organization::query()->where('ruc', '20123456786')->first();
        $vet = User::query()->where('email', 'vet@vms.test')->first();
        if ($organization === null || $vet === null) {
            return;
        }

        // El equipo de permisos es la clínica: sin esto el veterinario no tendría permisos al confirmar alergias.
        app(PermissionRegistrar::class)->setPermissionsTeamId($organization->id);
        Auth::setUser($vet);
        app(TenantContext::class)->runAs($organization->id, function () use ($vet): void {
            $this->linkVeterinarian($vet);
            foreach ($this->households() as $household) {
                $this->seed($household);
            }
        });
    }

    /**
     * Quien atiende una consulta debe estar vinculado a una ficha de personal: así cada registro clínico tiene autor.
     * Emitir recetas exige además una credencial verificada y vigente (C03); aquí queda lista para poder probarlo.
     */
    private function linkVeterinarian(User $vet): void
    {
        $staff = Staff::query()->where('user_id', $vet->id)->first() ?? Staff::query()->create([
            'user_id' => $vet->id, 'full_name' => 'Dra. Sofía Martínez (ejemplo)', 'document_type' => 'dni', 'document_number' => '90000100', 'job_title' => 'Veterinaria',
        ]);
        if (Credential::query()->where('staff_id', $staff->id)->exists()) {
            return;
        }
        $credential = new Credential(['staff_id' => $staff->id, 'type' => Credential::TYPE_CMVP, 'number' => '90000', 'expires_at' => now()->addYears(2)->toDateString()]);
        $credential->forceFill(['status' => Credential::STATUS_VERIFIED, 'verified_at' => now()])->save();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function households(): array
    {
        return [
            [
                'client' => ['full_name' => 'Ana Lucía Torres (ejemplo)', 'document_number' => '90000001', 'phone' => '987 111 001', 'email' => 'ana.torres@ejemplo.test'],
                'patients' => [[
                    'name' => 'Max', 'species' => 'dog', 'sex' => 'male', 'color' => 'dorado', 'birth_date' => '2020-03-14', 'birth_precision' => 'day', 'microchip' => '985112003000001',
                    'weights' => [27.5, 28.2],
                    'allergies' => [['category' => 'drug', 'substance' => 'Penicilina', 'severity' => 'life_threatening', 'reaction' => 'Anafilaxia', 'source' => 'previous_vet']],
                    'history' => [['kind' => 'chronic', 'title' => 'Displasia de cadera', 'source' => 'own_clinic']],
                    'alerts' => [['kind' => 'handling_risk', 'severity' => 'critical', 'title' => 'Muerde al manipular', 'detail' => 'Usar bozal.']],
                ]],
            ],
            [
                'client' => ['full_name' => 'Carlos Mendoza (ejemplo)', 'document_number' => '90000002', 'phone' => '987 111 002', 'email' => null],
                'patients' => [
                    [
                        'name' => 'Luna', 'species' => 'cat', 'sex' => 'female', 'color' => 'gris atigrada', 'birth_date' => '2022-08-01', 'birth_precision' => 'month', 'microchip' => null,
                        'weights' => [3.9],
                        'allergies' => [['category' => 'food', 'substance' => 'Pollo', 'severity' => 'mild', 'reaction' => 'Picazón', 'source' => 'owner']],
                        'history' => [],
                        'alerts' => [],
                    ],
                    [
                        'name' => 'Rocky', 'species' => 'dog', 'sex' => 'male', 'color' => 'blanco con manchas negras', 'birth_date' => '2018-01-01', 'birth_precision' => 'year', 'microchip' => null,
                        'weights' => [11.0],
                        'allergies' => [],
                        'history' => [['kind' => 'chronic', 'title' => 'Dermatitis atópica', 'source' => 'own_clinic'], ['kind' => 'surgical', 'title' => 'Cirugía de cadera', 'source' => 'owner']],
                        'alerts' => [['kind' => 'restriction', 'severity' => 'warning', 'title' => 'No entregar sin autorización del titular', 'detail' => null]],
                    ],
                ],
            ],
            [
                'client' => ['full_name' => 'Valeria Gómez (ejemplo)', 'document_number' => '90000003', 'phone' => '987 111 003', 'email' => 'valeria.gomez@ejemplo.test'],
                'patients' => [[
                    'name' => 'Milo', 'species' => 'dog', 'sex' => 'male', 'color' => 'crema', 'birth_date' => null, 'birth_precision' => 'unknown', 'microchip' => null,
                    'weights' => [],
                    'allergies' => [],
                    'history' => [],
                    'alerts' => [],
                ]],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $household
     */
    private function seed(array $household): void
    {
        /** @var array<string, string|null> $info */
        $info = $household['client'];
        if (Client::query()->where('document_number', $info['document_number'])->exists()) {
            return;
        }

        $contacts = [['type' => 'phone', 'value' => $info['phone']]];
        if ($info['email'] !== null) {
            $contacts[] = ['type' => 'email', 'value' => $info['email']];
        }
        $client = app(SaveClient::class)->create([
            'kind' => 'person', 'full_name' => $info['full_name'], 'document_type' => 'dni', 'document_number' => $info['document_number'], 'contacts' => $contacts,
        ], true);

        /** @var list<array<string, mixed>> $patients */
        $patients = $household['patients'];
        foreach ($patients as $data) {
            $patient = app(SavePatient::class)->create([
                'name' => $data['name'], 'species' => $data['species'], 'sex' => $data['sex'], 'color' => $data['color'], 'birth_date' => $data['birth_date'],
                'birth_precision' => $data['birth_precision'], 'microchip' => $data['microchip'], 'owners' => [['client_id' => $client->id, 'is_primary' => true]],
            ]);
            foreach ($data['weights'] as $kg) {
                PatientWeight::query()->create(['patient_id' => $patient->id, 'weight_kg' => $kg, 'measured_at' => now()->subDays(2), 'recorded_by' => Auth::id()]);
            }
            foreach ($data['allergies'] as $allergy) {
                app(SavePatientBackground::class)->addAllergy($patient, $allergy, true);
            }
            foreach ($data['history'] as $item) {
                app(SavePatientBackground::class)->addHistory($patient, $item, true);
            }
            foreach ($data['alerts'] as $alert) {
                app(SavePatientAlert::class)->add($patient, $alert);
            }
        }
    }
}
