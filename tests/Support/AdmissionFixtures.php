<?php

use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Patients\Models\PatientOwner;
use App\Modules\Scheduling\Domain\AppointmentStatus;
use App\Modules\Scheduling\Models\Appointment;
use Carbon\CarbonImmutable;

/**
 * Clínica con paciente, agenda y un veterinario con la sede asignada.
 *
 * @return array{0: array<string, mixed>, 1: string, 2: array<string, mixed>, 3: User}
 */
function clinicaDeAdmision(mixed $test): array
{
    [$clinica, $paciente] = clinicaConPaciente($test);
    $agenda = agendaDe($clinica);
    $vet = personaConRol($clinica, 'vet@alfa.test', 'veterinarian');
    $vet->branchScopes()->attach($clinica['branch']->id, ['organization_id' => $clinica['organization']->id]);

    return [$clinica, $paciente, $agenda, $vet];
}

/**
 * Una cita de hoy, creada directo: la agenda no deja reservar horas pasadas.
 *
 * @param  array<string, mixed>  $clinica
 * @param  array<string, mixed>  $agenda
 */
function citaDeHoy(array $clinica, string $paciente, array $agenda, AppointmentStatus $estado = AppointmentStatus::Confirmed): Appointment
{
    return app(TenantContext::class)->runAs($clinica['organization']->id, function () use ($clinica, $paciente, $agenda, $estado): Appointment {
        $owner = PatientOwner::query()->where('patient_id', $paciente)->firstOrFail();
        $inicio = CarbonImmutable::now()->utc();
        $cita = new Appointment([
            'code' => 'CIT-TEST-'.random_int(1000, 9999), 'patient_id' => $paciente, 'client_id' => $owner->client_id,
            'service_id' => $agenda['service'], 'staff_id' => $agenda['staff'], 'starts_at' => $inicio, 'ends_at' => $inicio->addMinutes(30),
            'blocks_until' => $inicio->addMinutes(30), 'status' => $estado, 'visit_reason' => 'Vacuna anual', 'priority' => 'normal', 'channel' => 'phone',
        ]);
        $cita->branch_id = $clinica['branch']->id;
        $cita->save();

        return $cita;
    }, $clinica['branch']->id);
}
