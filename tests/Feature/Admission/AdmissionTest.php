<?php

use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Admission\Models\Admission;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientOwner;
use App\Modules\Scheduling\Domain\AppointmentStatus;
use App\Modules\Scheduling\Models\Appointment;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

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

/** Una cita de hoy, creada directo: la agenda no deja reservar horas pasadas. */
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

it('recepción registra la llegada con cita: la admisión nace en espera y la cita pasa a «en espera»', function (): void {
    [$clinica, $paciente, $agenda] = clinicaDeAdmision($this);
    $cita = citaDeHoy($clinica, $paciente, $agenda, AppointmentStatus::Pending);
    $this->actingAs($clinica['recepcion']);

    $this->postJson('/api/v1/admission/admissions', ['appointment_id' => $cita->id])->assertCreated()
        ->assertJsonPath('data.status', 'waiting')->assertJsonPath('data.priority', 'scheduled')->assertJsonPath('data.priority_label', 'Programado')
        ->assertJsonPath('data.patient.name', 'Max')->assertJsonPath('data.client.name', 'José Pérez Quispe')->assertJsonPath('data.visit_reason', 'Vacuna anual')
        ->assertJsonPath('data.code', sprintf('ADM-%d-000001', now()->year))->assertJsonPath('data.appointment.id', $cita->id)
        ->assertJsonPath('data.staff.name', 'Dra. Rosa Vega');

    expect($cita->fresh()->status)->toBe(AppointmentStatus::Waiting);
    // Una cita se recibe una sola vez.
    $this->postJson('/api/v1/admission/admissions', ['appointment_id' => $cita->id])->assertStatus(409);
});

it('sin cita se admite como prioritario y no se admite dos veces al mismo paciente', function (): void {
    [$clinica, $paciente] = clinicaDeAdmision($this);
    $this->actingAs($clinica['recepcion']);

    $this->postJson('/api/v1/admission/admissions', ['patient_id' => $paciente, 'visit_reason' => 'Cojea'])->assertCreated()
        ->assertJsonPath('data.priority', 'priority')->assertJsonPath('data.appointment', null);
    $this->postJson('/api/v1/admission/admissions', ['patient_id' => $paciente])->assertStatus(409)->assertJsonPath('code', 'already_admitted');
    $this->postJson('/api/v1/admission/admissions', [])->assertUnprocessable();
});

it('no se admite una cita de otro día, ni a un paciente fallecido', function (): void {
    [$clinica, $paciente, $agenda] = clinicaDeAdmision($this);
    $this->actingAs($clinica['recepcion']);
    $futura = $this->postJson('/api/v1/scheduling/appointments', citaValida($agenda, $paciente))->assertCreated()->json('data.id');

    $this->postJson('/api/v1/admission/admissions', ['appointment_id' => $futura])->assertUnprocessable()->assertJsonValidationErrors('appointment_id');

    app(TenantContext::class)->runAs($clinica['organization']->id, fn () => Patient::query()->whereKey($paciente)->update(['status' => 'deceased']));
    $this->postJson('/api/v1/admission/admissions', ['patient_id' => $paciente])->assertStatus(409);
});

it('el triaje guarda la hoja y los signos vitales, cambia la prioridad con historial y deja esperando atención', function (): void {
    [$clinica, $paciente, , $vet] = clinicaDeAdmision($this);
    $this->actingAs($clinica['recepcion']);
    $id = $this->postJson('/api/v1/admission/admissions', ['patient_id' => $paciente])->assertCreated()->json('data.id');

    $this->actingAs($vet);
    $this->postJson("/api/v1/admission/admissions/{$id}/triage", [
        'consciousness' => 'depressed', 'hydration' => 'mild', 'pain' => 7, 'flags' => ['bleeding'], 'observation' => 'Herida en la pata',
        'priority' => 'urgent', 'priority_note' => 'Sangrado activo',
        'vitals' => ['weight_kg' => 12.5, 'temperature_c' => 39.4, 'heart_rate' => 120],
    ])->assertOk()->assertJsonPath('data.status', 'waiting_care')->assertJsonPath('data.priority', 'urgent')->assertJsonPath('data.triaged', true)
        ->assertJsonPath('data.flags.0', 'bleeding');

    $detalle = $this->getJson("/api/v1/admission/admissions/{$id}")->assertOk();
    $detalle->assertJsonPath('data.vitals.0.temperature_c', '39.4')->assertJsonPath('data.vitals.0.measured_by', 'Veterinarian')
        ->assertJsonPath('data.triage.0.pain', 7)->assertJsonPath('data.triage.0.assessed_by', 'Veterinarian')
        ->assertJsonPath('data.priority_history.0.to', 'Prioritario')->assertJsonPath('data.priority_history.1.from', 'Prioritario')
        ->assertJsonPath('data.priority_history.1.to', 'Urgente')->assertJsonPath('data.priority_history.1.note', 'Sangrado activo');
    // El peso medido también entra a la curva de peso del paciente.
    $this->getJson("/api/v1/patients/{$paciente}")->assertOk()->assertJsonPath('data.weights.0.weight_kg', '12.500');
});

it('valida los rangos de los signos vitales y las escalas del triaje', function (): void {
    [$clinica, $paciente, , $vet] = clinicaDeAdmision($this);
    $this->actingAs($clinica['recepcion']);
    $id = $this->postJson('/api/v1/admission/admissions', ['patient_id' => $paciente])->assertCreated()->json('data.id');
    $this->actingAs($vet);

    $this->postJson("/api/v1/admission/admissions/{$id}/triage", ['hydration' => 'mojado', 'pain' => 11, 'flags' => ['rayos'], 'vitals' => ['temperature_c' => 380]])
        ->assertUnprocessable()->assertJsonValidationErrors(['hydration', 'pain', 'flags.0', 'vitals.temperature_c']);
    $this->postJson("/api/v1/admission/admissions/{$id}/vitals", [])->assertUnprocessable();
    $this->postJson("/api/v1/admission/admissions/{$id}/vitals", ['bp_systolic' => 100, 'bp_diastolic' => 120])->assertUnprocessable()->assertJsonValidationErrors('bp_diastolic');
    $this->postJson("/api/v1/admission/admissions/{$id}/vitals", ['heart_rate' => 90, 'spo2' => 97])->assertCreated()->assertJsonPath('data.heart_rate', 90);
});

it('el destino registra quién lo decide; en atención arrastra la cita y al finalizar queda atendida', function (): void {
    [$clinica, $paciente, $agenda, $vet] = clinicaDeAdmision($this);
    $cita = citaDeHoy($clinica, $paciente, $agenda);
    $this->actingAs($clinica['recepcion']);
    $id = $this->postJson('/api/v1/admission/admissions', ['appointment_id' => $cita->id])->assertCreated()->json('data.id');

    $this->actingAs($vet);
    $this->postJson("/api/v1/admission/admissions/{$id}/destination", ['destination' => 'consult', 'note' => 'Con la Dra. Vega'])->assertOk()
        ->assertJsonPath('data.destination', 'consult')->assertJsonPath('data.status', 'waiting_care');
    $version = $this->getJson("/api/v1/admission/admissions/{$id}")->json('data.lock_version');

    $this->postJson("/api/v1/admission/admissions/{$id}/transition", ['to' => 'in_care', 'lock_version' => $version])->assertOk()->assertJsonPath('data.status', 'in_care');
    expect($cita->fresh()->status)->toBe(AppointmentStatus::InService);
    $version = $this->getJson("/api/v1/admission/admissions/{$id}")->json('data.lock_version');
    $this->postJson("/api/v1/admission/admissions/{$id}/transition", ['to' => 'done', 'lock_version' => $version])->assertOk()->assertJsonPath('data.status', 'done');
    expect($cita->fresh()->status)->toBe(AppointmentStatus::Done);
    // Cerrada, ya no admite cambios.
    $this->postJson("/api/v1/admission/admissions/{$id}/vitals", ['heart_rate' => 80])->assertStatus(409)->assertJsonPath('code', 'admission_closed');
});

it('un destino de hospitalización permite finalizar sin pasar por consulta; uno de consulta no', function (): void {
    [$clinica, $paciente, , $vet] = clinicaDeAdmision($this);
    $this->actingAs($clinica['recepcion']);
    $id = $this->postJson('/api/v1/admission/admissions', ['patient_id' => $paciente])->assertCreated()->json('data.id');
    $this->actingAs($vet);

    $this->postJson("/api/v1/admission/admissions/{$id}/destination", ['destination' => 'consult'])->assertOk();
    $version = $this->getJson("/api/v1/admission/admissions/{$id}")->json('data.lock_version');
    $this->postJson("/api/v1/admission/admissions/{$id}/transition", ['to' => 'done', 'lock_version' => $version])->assertStatus(409)->assertJsonPath('code', 'destination_required');

    $this->postJson("/api/v1/admission/admissions/{$id}/destination", ['destination' => 'hospitalization'])->assertOk();
    $version = $this->getJson("/api/v1/admission/admissions/{$id}")->json('data.lock_version');
    $this->postJson("/api/v1/admission/admissions/{$id}/transition", ['to' => 'done', 'lock_version' => $version])->assertOk();
});

it('cancelar exige un motivo de lista y es de recepción; recepción no hace triaje', function (): void {
    [$clinica, $paciente] = clinicaDeAdmision($this);
    $this->actingAs($clinica['recepcion']);
    $id = $this->postJson('/api/v1/admission/admissions', ['patient_id' => $paciente])->assertCreated()->json('data.id');

    $this->postJson("/api/v1/admission/admissions/{$id}/triage", ['pain' => 3])->assertForbidden();
    $this->postJson("/api/v1/admission/admissions/{$id}/destination", ['destination' => 'consult'])->assertForbidden();
    $this->postJson("/api/v1/admission/admissions/{$id}/transition", ['to' => 'in_care', 'lock_version' => 0])->assertForbidden();

    $this->postJson("/api/v1/admission/admissions/{$id}/transition", ['to' => 'cancelled', 'lock_version' => 0])->assertUnprocessable();
    $this->postJson("/api/v1/admission/admissions/{$id}/transition", ['to' => 'cancelled', 'reason_code' => 'left_before_care', 'lock_version' => 0])->assertOk()
        ->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.status_reason', 'Se retiró antes de ser atendido');
    $this->getJson('/api/v1/reasons?category=admission_cancellation')->assertOk()->assertJsonCount(4, 'data');
});

it('la cola ordena por prioridad y llegada, y oculta lo clínico a quien no hace triaje', function (): void {
    [$clinica, $paciente, , $vet] = clinicaDeAdmision($this);
    $this->actingAs($clinica['recepcion']);
    $id = $this->postJson('/api/v1/admission/admissions', ['patient_id' => $paciente, 'priority' => 'emergency'])->assertCreated()->json('data.id');
    $this->actingAs($vet);
    $this->postJson("/api/v1/admission/admissions/{$id}/triage", ['flags' => ['seizures']])->assertOk();

    $this->getJson('/api/v1/admission/admissions')->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.priority_label', 'Emergencia')->assertJsonPath('data.0.flags.0', 'seizures');

    $this->actingAs($clinica['recepcion']);
    $cola = $this->getJson('/api/v1/admission/admissions')->assertOk();
    $cola->assertJsonPath('data.0.flags', []);
    $this->getJson("/api/v1/admission/admissions/{$id}")->assertOk()->assertJsonMissingPath('data.triage')->assertJsonMissingPath('data.vitals');
    $this->getJson('/api/v1/admission/scales')->assertOk()->assertJsonPath('data.vital_units.weight_kg', 'kg');
    // Quien no ve admisiones no entra.
    $this->actingAs($clinica['tecnico']);
    $this->getJson('/api/v1/admission/admissions')->assertForbidden();
});

it('quien solo ve la cola no registra llegadas', function (): void {
    [$clinica, $paciente] = clinicaDeAdmision($this);
    $this->actingAs($clinica['admin']);
    $this->getJson('/api/v1/admission/admissions')->assertOk();
    $this->postJson('/api/v1/admission/admissions', ['patient_id' => $paciente])->assertForbidden();
    expect(Admission::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('un veterinario no alcanza las admisiones de otra clínica: responden como si no existieran', function (): void {
    [$clinica, , , $vet] = clinicaDeAdmision($this);
    [$zeta, $pacienteZeta] = clinicaConPaciente($this, '20987654321', 'zeta');
    $ajena = app(TenantContext::class)->runAs($zeta['organization']->id, function () use ($zeta, $pacienteZeta): Admission {
        $owner = PatientOwner::query()->where('patient_id', $pacienteZeta)->firstOrFail();
        $admision = new Admission(['code' => 'ADM-ZETA-9', 'patient_id' => $pacienteZeta, 'client_id' => $owner->client_id, 'status' => 'waiting', 'priority' => 'priority', 'arrived_at' => now()]);
        $admision->branch_id = $zeta['branch']->id;
        $admision->save();

        return $admision;
    }, $zeta['branch']->id);
    $this->actingAs($vet);

    $this->getJson("/api/v1/admission/admissions/{$ajena->id}")->assertNotFound();
    $this->postJson("/api/v1/admission/admissions/{$ajena->id}/triage", ['pain' => 5])->assertNotFound();
    $this->postJson("/api/v1/admission/admissions/{$ajena->id}/vitals", ['heart_rate' => 80])->assertNotFound();
    $this->postJson("/api/v1/admission/admissions/{$ajena->id}/priority", ['priority' => 'critical'])->assertNotFound();
    $this->postJson("/api/v1/admission/admissions/{$ajena->id}/destination", ['destination' => 'consult'])->assertNotFound();
    $this->postJson("/api/v1/admission/admissions/{$ajena->id}/transition", ['to' => 'in_care', 'lock_version' => 0])->assertNotFound();
    $this->postJson('/api/v1/admission/admissions', ['patient_id' => $pacienteZeta])->assertUnprocessable();
    expect($ajena->fresh()?->status->value)->toBe('waiting');
});
