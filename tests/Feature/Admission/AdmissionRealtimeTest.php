<?php

use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Admission\Application\AdmissionQueueChannel;
use App\Modules\Admission\Application\Events\AdmissionQueueChanged;
use App\Modules\Organization\Models\Branch;
use App\Modules\Scheduling\Domain\AppointmentStatus;
use Illuminate\Support\Facades\Event;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
});

it('cada cambio de la cola avisa a la sede con un evento que no lleva datos personales', function (): void {
    [$clinica, $paciente, $agenda] = clinicaDeAdmision($this);
    $cita = citaDeHoy($clinica, $paciente, $agenda, AppointmentStatus::Pending);
    $this->actingAs($clinica['recepcion']);
    Event::fake([AdmissionQueueChanged::class]);

    $id = $this->postJson('/api/v1/admission/admissions', ['appointment_id' => $cita->id])->assertCreated()->json('data.id');

    Event::assertDispatched(AdmissionQueueChanged::class, function (AdmissionQueueChanged $evento) use ($clinica, $id): bool {
        return $evento->organizationId === $clinica['organization']->id
            && $evento->branchId === $clinica['branch']->id
            && $evento->broadcastWith() === ['admission_id' => $id]
            && $evento->broadcastAs() === 'queue.changed'
            && $evento->broadcastOn()[0]->name === 'private-admission.queue.'.$clinica['organization']->id.'.'.$clinica['branch']->id;
    });
});

it('solo escucha la cola quien la puede consultar por la API: su clínica, su sede y el permiso de verla', function (): void {
    [$clinica, , , $vet] = clinicaDeAdmision($this);
    $canal = app(AdmissionQueueChannel::class);
    $organizacion = $clinica['organization']->id;
    $sede = $clinica['branch']->id;

    expect($canal->authorize($clinica['recepcion'], $organizacion, $sede))->toBeTrue()
        ->and($canal->authorize($vet, $organizacion, $sede))->toBeTrue();

    // Sin permiso de admisión (técnico de imágenes).
    expect($canal->authorize($clinica['tecnico'], $organizacion, $sede))->toBeFalse();

    // Una sede de la misma clínica a la que no está asignado.
    $otraSede = app(TenantContext::class)->runAs($organizacion, fn () => Branch::query()->create([
        'name' => 'Sede norte', 'code' => 'NORTE', 'status' => 'active', 'timezone' => 'America/Lima',
    ])->id);
    expect($canal->authorize($vet, $organizacion, $otraSede))->toBeFalse();

    // Otra clínica, con su propia sede, nunca se ve desde esta.
    $ajena = clinicaDeClientes('20987654326', 'zeta');
    expect($canal->authorize($clinica['recepcion'], $ajena['organization']->id, $ajena['branch']->id))->toBeFalse()
        ->and($canal->authorize($ajena['recepcion'], $organizacion, $sede))->toBeFalse();
});

it('una cuenta suspendida deja de escuchar la cola', function (): void {
    [$clinica] = clinicaDeAdmision($this);
    $canal = app(AdmissionQueueChannel::class);
    $clinica['recepcion']->forceFill(['status' => User::STATUS_SUSPENDED])->save();

    expect($canal->authorize($clinica['recepcion']->fresh(), $clinica['organization']->id, $clinica['branch']->id))->toBeFalse();
});

it('si el servidor de tiempo real no responde, la llegada se registra igual', function (): void {
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'prueba', 'broadcasting.connections.reverb.secret' => 'prueba', 'broadcasting.connections.reverb.app_id' => '1',
        'broadcasting.connections.reverb.options' => ['host' => '127.0.0.1', 'port' => 1, 'scheme' => 'http', 'useTLS' => false],
    ]);
    [$clinica, $paciente, $agenda] = clinicaDeAdmision($this);
    $cita = citaDeHoy($clinica, $paciente, $agenda, AppointmentStatus::Pending);
    $this->actingAs($clinica['recepcion']);

    $this->postJson('/api/v1/admission/admissions', ['appointment_id' => $cita->id])->assertCreated()->assertJsonPath('data.status', 'waiting');
});
