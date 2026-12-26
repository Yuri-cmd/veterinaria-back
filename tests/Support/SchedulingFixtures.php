<?php

use App\Core\Tenancy\TenantContext;
use App\Modules\Organization\Domain\PeruHolidays;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Models\Resource;
use App\Modules\Scheduling\Models\AppointmentService;
use App\Modules\Staff\Models\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Prepara la agenda de una clínica de pruebas: la recepcionista y el técnico atienden en la sede principal, que abre
 * todos los días de 09:00 a 18:00, con un consultorio, un profesional y los servicios iniciales.
 *
 * @param  array<string, mixed>  $clinica  lo que devuelve clinicaDeClientes()
 * @return array{branch: string, resource: string, staff: string, service: string, date: string}
 */
function agendaDe(array $clinica): array
{
    /** @var Organization $organization */
    $organization = $clinica['organization'];
    /** @var Branch $branch */
    $branch = $clinica['branch'];

    foreach (['recepcion', 'tecnico'] as $persona) {
        $clinica[$persona]->branchScopes()->attach($branch->id, ['organization_id' => $organization->id]);
    }
    foreach (range(1, 7) as $weekday) {
        DB::table('branch_hours')->insert(['id' => (string) str()->ulid(), 'organization_id' => $organization->id, 'branch_id' => $branch->id, 'weekday' => $weekday, 'opens_at' => '09:00', 'closes_at' => '18:00']);
    }

    return app(TenantContext::class)->runAs($organization->id, function () use ($branch): array {
        $resource = Resource::query()->create(['branch_id' => $branch->id, 'name' => 'Consultorio 1', 'code' => 'C1', 'type' => 'consulting_room', 'capacity' => 1, 'is_exclusive' => true, 'is_active' => true]);
        $staff = new Staff(['full_name' => 'Dra. Rosa Vega', 'document_type' => 'dni', 'document_number' => '40111222', 'job_title' => 'Veterinaria']);
        $staff->save();
        $service = AppointmentService::query()->where('name', 'Consulta general')->firstOrFail();

        return ['branch' => $branch->id, 'resource' => $resource->id, 'staff' => $staff->id, 'service' => $service->id, 'date' => proximoDiaHabil()];
    });
}

/** Un día futuro sin feriado, para que las pruebas no dependan del calendario. */
function proximoDiaHabil(int $desdeDias = 10): string
{
    $day = CarbonImmutable::now('America/Lima')->addDays($desdeDias)->startOfDay();
    while (PeruHolidays::nameOf($day) !== null) {
        $day = $day->addDay();
    }

    return $day->toDateString();
}

/**
 * @param  array<string, mixed>  $agenda
 * @param  array<string, mixed>  $override
 * @return array<string, mixed>
 */
function citaValida(array $agenda, string $paciente, array $override = []): array
{
    return ['patient_id' => $paciente, 'service_id' => $agenda['service'], 'resource_id' => $agenda['resource'], 'staff_id' => $agenda['staff'], 'date' => $agenda['date'], 'start_time' => '09:00', 'visit_reason' => 'Control anual', ...$override];
}
