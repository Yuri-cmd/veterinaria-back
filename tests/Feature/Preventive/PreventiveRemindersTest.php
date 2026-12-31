<?php

use App\Core\Messaging\Outbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    config(['sanctum.stateful' => ['spa.test'], 'messaging.send_from' => '00:00', 'messaging.send_until' => '23:59']);
    $this->withHeader('Origin', 'http://spa.test');
    Mail::fake();
});

/** Deja un refuerzo pendiente a `$dias` de hoy. @return array{0: array<string, mixed>, 1: string} clínica y paciente */
function refuerzoEn(mixed $test, int $dias): array
{
    [$clinica, $paciente, , $producto] = clinicaConVacuna($test);
    $test->postJson('/api/v1/preventive/applications', [
        'patient_id' => $paciente, 'product_id' => $producto, 'applied_on' => hoyEnLima(-1), 'next_due_on' => hoyEnLima(max($dias, 1)),
    ])->assertCreated();

    return [$clinica, $paciente];
}

it('avisa una sola vez al tutor, sin nombrar el producto, y la lista lo muestra', function (): void {
    refuerzoEn($this, 5);

    $this->artisan('vms:preventive-reminders:run')->assertSuccessful();
    $this->artisan('vms:preventive-reminders:run')->assertSuccessful();

    $mensajes = DB::table('outbound_messages')->where('template', 'preventive_reminder')->get();
    expect($mensajes)->toHaveCount(1)
        ->and($mensajes[0]->status)->toBe('queued')
        ->and($mensajes[0]->body)->toContain('control preventivo')->not->toContain('Vacuna de prueba');
    app(Outbox::class)->dispatchDue();
    expect(DB::table('outbound_messages')->value('status'))->toBe('sent');
    $this->getJson('/api/v1/preventive/due')->assertOk()->assertJsonPath('data.0.reminder.label', 'Avisado por correo');
});

it('no avisa antes de tiempo ni lo que ya venció', function (int $dias): void {
    refuerzoEn($this, $dias);
    // La fecha se mueve en la base: la pantalla no deja poner una anterior a la aplicación.
    DB::table('preventive_schedules')->where('status', 'pending')->update(['due_on' => hoyEnLima($dias)]);

    $this->artisan('vms:preventive-reminders:run')->assertSuccessful();

    expect(DB::table('outbound_messages')->count())->toBe(0);
})->with([30, -2]);

it('si el tutor no puede recibirlo queda el motivo, y si el refuerzo cambia no sale', function (): void {
    [, $paciente] = refuerzoEn($this, 3);
    $this->artisan('vms:preventive-reminders:run');
    DB::table('preventive_schedules')->where('patient_id', $paciente)->update(['status' => 'cancelled']);
    app(Outbox::class)->dispatchDue();
    expect(DB::table('outbound_messages')->value('status'))->toBe('cancelled');
    Mail::assertNothingSent();

    DB::table('outbound_messages')->delete();
    DB::table('preventive_schedules')->where('patient_id', $paciente)->update(['status' => 'pending']);
    DB::table('client_contacts')->where('type', 'email')->delete();
    $this->artisan('vms:preventive-reminders:run');
    expect(DB::table('outbound_messages')->value('suppression_reason'))->toBe('no_email');
    $this->getJson('/api/v1/preventive/due')->assertJsonPath('data.0.reminder.label', 'Sin correo: llamar');
});
