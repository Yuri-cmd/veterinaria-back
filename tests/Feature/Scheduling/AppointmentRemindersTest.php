<?php

use App\Core\Messaging\Channel;
use App\Core\Messaging\Contracts\MessagingProvider;
use App\Core\Messaging\Exceptions\MessagingException;
use App\Core\Messaging\MessageStatus;
use App\Core\Messaging\Models\OutboundMessage;
use App\Core\Messaging\Outbox;
use App\Core\Messaging\Providers\MailProvider;
use App\Core\Tenancy\TenantContext;
use App\Modules\Clients\Models\Client;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientOwner;
use App\Modules\Scheduling\Application\Reminders\AppointmentReminders;
use App\Modules\Scheduling\Models\Appointment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test']]);
    $this->withHeader('Origin', 'http://spa.test');
    // Un martes a las 15:00 en Lima: dentro del horario permitido de envío.
    $this->travelTo(CarbonImmutable::parse('2027-02-02 15:00', 'America/Lima'));
});

/** Crea una cita directamente (sin pasar por el horario de la sede) que empieza dentro de `$horas` horas. */
function citaEnHoras(array $clinica, array $agenda, string $paciente, float $horas = 5, string $estado = 'confirmed'): Appointment
{
    return app(TenantContext::class)->runAs($clinica['organization']->id, function () use ($agenda, $paciente, $horas, $estado): Appointment {
        $inicio = CarbonImmutable::now()->addMinutes((int) ($horas * 60));
        $cita = new Appointment([
            'code' => 'CIT-R-'.str()->random(6), 'patient_id' => $paciente, 'client_id' => PatientOwner::query()->where('patient_id', $paciente)->value('client_id'),
            'service_id' => $agenda['service'], 'staff_id' => $agenda['staff'], 'resource_id' => $agenda['resource'],
            'starts_at' => $inicio, 'ends_at' => $inicio->addMinutes(30), 'blocks_until' => $inicio->addMinutes(35), 'status' => $estado, 'visit_reason' => 'Vómitos desde ayer',
        ]);
        $cita->branch_id = $agenda['branch'];
        $cita->save();

        return $cita;
    });
}

function correosEnviados(): int
{
    return count(app('mailer')->getSymfonyTransport()->messages());
}

/** Un proveedor que falla las primeras `$fallos` veces y luego entrega; cuenta lo que realmente entregó. */
function proveedorInestable(int $fallos, bool $reintentable = true): object
{
    $proveedor = new class($fallos, $reintentable) implements MessagingProvider
    {
        public int $entregados = 0;

        public int $llamadas = 0;

        public function __construct(private int $fallos, private bool $reintentable) {}

        public function channel(): Channel
        {
            return Channel::Email;
        }

        public function send(OutboundMessage $message): void
        {
            $this->llamadas++;
            if ($this->llamadas <= $this->fallos) {
                throw $this->reintentable ? MessagingException::unavailable('El proveedor no respondió.') : MessagingException::rejected('Dirección inválida.');
            }
            $this->entregados++;
        }
    };
    app()->instance(MailProvider::class, $proveedor);

    return $proveedor;
}

it('encola el recordatorio de una cita próxima, sin información clínica, y correrlo dos veces no lo duplica', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    citaEnHoras($clinica, $agenda, $paciente, 5);

    expect(app(AppointmentReminders::class)->queueDue())->toBe(['queued' => 1, 'suppressed' => 0]);
    expect(app(AppointmentReminders::class)->queueDue())->toBe(['queued' => 0, 'suppressed' => 0]);

    $mensaje = OutboundMessage::query()->withoutGlobalScopes()->sole();
    expect($mensaje->status)->toBe(MessageStatus::Queued)->and($mensaje->to_address)->toBe('jose.perez@correo.test')
        ->and($mensaje->subject_line)->toContain('Recordatorio de cita')
        ->and($mensaje->body)->toContain('Hola José Pérez Quispe')->toContain('la cita de Max')->toContain('a las 20:00')
        // R14: ni el servicio ni el motivo de la visita salen por correo.
        ->and($mensaje->body)->not->toContain('Consulta general')->not->toContain('Vómitos');
});

it('no encola citas lejanas, canceladas ni por confirmar solicitadas por la web', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    citaEnHoras($clinica, $agenda, $paciente, 48);
    citaEnHoras($clinica, $agenda, $paciente, 6, 'cancelled');
    citaEnHoras($clinica, $agenda, $paciente, 7, 'requested');
    citaEnHoras($clinica, $agenda, $paciente, 0.5);

    expect(app(AppointmentReminders::class)->queueDue())->toBe(['queued' => 0, 'suppressed' => 0]);
});

it('entrega el recordatorio por correo y no lo repite aunque el proceso corra otra vez', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    citaEnHoras($clinica, agendaDe($clinica), $paciente, 5);

    $this->artisan('vms:reminders:run')->assertSuccessful();
    $this->artisan('vms:reminders:run')->assertSuccessful();

    $mensaje = OutboundMessage::query()->withoutGlobalScopes()->sole();
    expect($mensaje->status)->toBe(MessageStatus::Sent)->and($mensaje->attempts)->toBe(1)->and($mensaje->sent_at)->not->toBeNull()
        ->and(correosEnviados())->toBe(1);
});

it('suprime con su motivo: paciente fallecido, tutor sin avisos o sin correo (C13)', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $cita = citaEnHoras($clinica, $agenda, $paciente, 5);
    $cliente = Client::query()->withoutGlobalScopes()->findOrFail($cita->client_id);
    $razon = fn () => OutboundMessage::query()->withoutGlobalScopes()->latest('id')->firstOrFail();

    DB::table('patients')->where('id', $paciente)->update(['status' => Patient::STATUS_DECEASED]);
    app(AppointmentReminders::class)->compose($cita, manual: true);
    expect($razon()->status)->toBe(MessageStatus::Suppressed)->and($razon()->suppression_reason)->toBe('patient_deceased');

    DB::table('patients')->where('id', $paciente)->update(['status' => Patient::STATUS_ACTIVE]);
    $cliente->forceFill(['operational_opt_in' => false])->save();
    app(AppointmentReminders::class)->compose($cita->refresh(), manual: true);
    expect($razon()->suppression_reason)->toBe('client_opt_out');

    $cliente->forceFill(['operational_opt_in' => true])->save();
    DB::table('client_contacts')->where('client_id', $cliente->id)->where('type', 'email')->delete();
    app(AppointmentReminders::class)->compose($cita->refresh()->unsetRelations(), manual: true);
    expect($razon()->suppression_reason)->toBe('no_email')->and(correosEnviados())->toBe(0);
});

it('si la cita se cancela después de encolar, el recordatorio no sale', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $cita = citaEnHoras($clinica, agendaDe($clinica), $paciente, 5);
    app(AppointmentReminders::class)->queueDue();

    DB::table('appointments')->where('id', $cita->id)->update(['status' => 'cancelled']);
    app(Outbox::class)->dispatchDue();

    $mensaje = OutboundMessage::query()->withoutGlobalScopes()->sole();
    expect($mensaje->status)->toBe(MessageStatus::Cancelled)->and($mensaje->suppression_reason)->toBe('appointment_changed')->and(correosEnviados())->toBe(0);
});

it('si el paciente fallece después de encolar, el recordatorio no sale (C13)', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    citaEnHoras($clinica, agendaDe($clinica), $paciente, 5);
    app(AppointmentReminders::class)->queueDue();

    DB::table('patients')->where('id', $paciente)->update(['status' => Patient::STATUS_DECEASED]);
    app(Outbox::class)->dispatchDue();

    expect(OutboundMessage::query()->withoutGlobalScopes()->sole()->suppression_reason)->toBe('patient_deceased')->and(correosEnviados())->toBe(0);
});

it('respeta el horario permitido: de noche espera y sale a las 08:00 de la clínica', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    citaEnHoras($clinica, agendaDe($clinica), $paciente, 15);
    $this->travelTo(CarbonImmutable::parse('2027-02-02 22:00', 'America/Lima'));
    // La cita (15 h después de las 15:00) sigue dentro de las 24 h previas a las 22:00.
    app(AppointmentReminders::class)->queueDue();

    app(Outbox::class)->dispatchDue();
    $mensaje = OutboundMessage::query()->withoutGlobalScopes()->sole();
    expect($mensaje->status)->toBe(MessageStatus::Queued)->and($mensaje->attempts)->toBe(0)->and(correosEnviados())->toBe(0)
        ->and($mensaje->next_attempt_at?->setTimezone('America/Lima')->format('Y-m-d H:i'))->toBe('2027-02-03 08:00');

    $this->travelTo(CarbonImmutable::parse('2027-02-03 08:01', 'America/Lima'));
    // La cita es a las 06:00 del 3 de febrero (Lima, 15 h tras las 15:00 del 2): ya empezó, así que el aviso se cancela.
    app(Outbox::class)->dispatchDue();
    expect(OutboundMessage::query()->withoutGlobalScopes()->sole()->status)->toBe(MessageStatus::Cancelled);
});

it('un proveedor caído no rompe nada: reintenta con espera y entrega una sola vez (C09, C10)', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    citaEnHoras($clinica, agendaDe($clinica), $paciente, 5);
    $proveedor = proveedorInestable(2);
    app(AppointmentReminders::class)->queueDue();

    app(Outbox::class)->dispatchDue();
    $mensaje = fn () => OutboundMessage::query()->withoutGlobalScopes()->sole();
    expect($mensaje()->status)->toBe(MessageStatus::Queued)->and($mensaje()->attempts)->toBe(1)->and($mensaje()->last_error)->toBe('El proveedor no respondió.');

    // Todavía no toca el segundo intento (espera de 5 minutos).
    app(Outbox::class)->dispatchDue();
    expect($proveedor->llamadas)->toBe(1);

    $this->travel(6)->minutes();
    app(Outbox::class)->dispatchDue();
    expect($mensaje()->attempts)->toBe(2)->and($mensaje()->status)->toBe(MessageStatus::Queued);

    $this->travel(31)->minutes();
    app(Outbox::class)->dispatchDue();
    app(Outbox::class)->dispatchDue();
    app(Outbox::class)->dispatchDue();

    expect($mensaje()->status)->toBe(MessageStatus::Sent)->and($mensaje()->attempts)->toBe(3)->and($proveedor->entregados)->toBe(1)->and($proveedor->llamadas)->toBe(3);
});

it('agotados los intentos pasa a fallido y no se reenvía solo; un rechazo del proveedor falla de inmediato', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    citaEnHoras($clinica, $agenda, $paciente, 5);
    $proveedor = proveedorInestable(99);
    app(AppointmentReminders::class)->queueDue();

    foreach ([0, 6, 31, 200] as $minutos) {
        $this->travel($minutos)->minutes();
        app(Outbox::class)->dispatchDue();
    }
    $mensaje = OutboundMessage::query()->withoutGlobalScopes()->sole();
    expect($mensaje->status)->toBe(MessageStatus::Failed)->and($mensaje->attempts)->toBe(3)->and($proveedor->llamadas)->toBe(3)->and($mensaje->next_attempt_at)->toBeNull();

    $this->travel(1)->days();
    OutboundMessage::query()->withoutGlobalScopes()->delete();
    $rechazo = proveedorInestable(99, reintentable: false);
    citaEnHoras($clinica, $agenda, $paciente, 4);
    app(AppointmentReminders::class)->queueDue();
    app(Outbox::class)->dispatchDue();
    expect(OutboundMessage::query()->withoutGlobalScopes()->sole()->status)->toBe(MessageStatus::Failed)->and($rechazo->llamadas)->toBe(1);
});

it('recepción envía un recordatorio manual aunque sea de noche; no se envía de citas canceladas', function (): void {
    // Son las 22:00 (ya pasó el horario permitido) y la cita es a las 06:00 del día siguiente. Se viaja antes de abrir
    // sesión: con horas de inactividad la sesión se bloquearía por el candado de pantalla.
    $this->travelTo(CarbonImmutable::parse('2027-02-02 22:00', 'America/Lima'));
    [$clinica, $paciente] = clinicaConPaciente($this);
    $agenda = agendaDe($clinica);
    $cita = citaEnHoras($clinica, $agenda, $paciente, 8);
    $this->actingAs($clinica['recepcion']);

    $this->postJson("/api/v1/scheduling/appointments/{$cita->id}/reminders")->assertCreated()
        ->assertJsonPath('data.status', 'sent')->assertJsonPath('data.is_manual', true)->assertJsonPath('data.to', 'j***@correo.test');
    expect(correosEnviados())->toBe(1);

    $this->getJson("/api/v1/scheduling/appointments/{$cita->id}/reminders")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.status_label', 'Enviado');

    DB::table('appointments')->where('id', $cita->id)->update(['status' => 'cancelled']);
    $this->postJson("/api/v1/scheduling/appointments/{$cita->id}/reminders")->assertStatus(409)->assertJsonPath('code', 'invalid_state');
});

it('un recordatorio manual sin correo queda suprimido con su motivo en lugar de fallar', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $cita = citaEnHoras($clinica, agendaDe($clinica), $paciente, 5);
    DB::table('client_contacts')->where('client_id', $cita->client_id)->where('type', 'email')->delete();
    $this->actingAs($clinica['recepcion']);

    $this->postJson("/api/v1/scheduling/appointments/{$cita->id}/reminders")->assertCreated()
        ->assertJsonPath('data.status', 'suppressed')->assertJsonPath('data.reason', 'El tutor no tiene un correo registrado.');
});

it('quien solo consulta ve los recordatorios pero no los envía', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    $cita = citaEnHoras($clinica, agendaDe($clinica), $paciente, 5);
    $this->actingAs($clinica['tecnico']);

    $this->getJson("/api/v1/scheduling/appointments/{$cita->id}/reminders")->assertOk();
    $this->postJson("/api/v1/scheduling/appointments/{$cita->id}/reminders")->assertForbidden();
});

it('con los recordatorios apagados no se encola nada', function (): void {
    [$clinica, $paciente] = clinicaConPaciente($this);
    citaEnHoras($clinica, agendaDe($clinica), $paciente, 5);
    config(['messaging.reminders.enabled' => false]);

    expect(app(AppointmentReminders::class)->queueDue())->toBe(['queued' => 0, 'suppressed' => 0]);
    Artisan::call('vms:reminders:run');
    expect(OutboundMessage::query()->withoutGlobalScopes()->count())->toBe(0);
});
