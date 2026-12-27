<?php

namespace App\Modules\Scheduling\Application\Reminders;

use App\Core\Messaging\Channel;
use App\Core\Messaging\MessageStatus;
use App\Core\Messaging\Models\OutboundMessage;
use App\Core\Messaging\Outbox;
use App\Core\Tenancy\TenantContext;
use App\Modules\Clients\Models\Client;
use App\Modules\Patients\Models\Patient;
use App\Modules\Scheduling\Domain\AppointmentStatus;
use App\Modules\Scheduling\Models\Appointment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Recordatorios de cita por correo. Se encolan en la bandeja de salida con una llave por cita y hora, así que correr el
 * proceso dos veces, o reintentar, nunca avisa dos veces (C09). Lo que no debe salir queda «suprimido» con su motivo:
 * paciente fallecido o inactivo (C13), tutor que no acepta avisos o sin correo. El texto no dice servicio ni motivo
 * de la visita: no se envía información clínica por un canal sin verificar (R14).
 */
final class AppointmentReminders
{
    public const TEMPLATE = 'appointment_reminder';

    public function __construct(private readonly Outbox $outbox, private readonly TenantContext $tenant) {}

    /**
     * Encola el recordatorio de las citas que empiezan dentro de la anticipación configurada. Recorre todas las clínicas.
     *
     * @return array{queued: int, suppressed: int}
     */
    public function queueDue(): array
    {
        $tally = ['queued' => 0, 'suppressed' => 0];
        if (! (bool) config('messaging.reminders.enabled', true)) {
            return $tally;
        }

        foreach (DB::table('organizations')->where('status', 'active')->pluck('id') as $organizationId) {
            $this->tenant->runAs((string) $organizationId, function () use ($organizationId, &$tally): void {
                $from = CarbonImmutable::now()->addMinutes((int) config('messaging.reminders.minimum_minutes', 60));
                $to = CarbonImmutable::now()->addHours((int) config('messaging.reminders.hours_before', 24));

                $appointments = Appointment::query()->withoutGlobalScopes()->where('organization_id', (string) $organizationId)
                    ->whereIn('status', [AppointmentStatus::Pending->value, AppointmentStatus::Confirmed->value])
                    ->whereBetween('starts_at', [$from, $to])->with(['patient', 'client.contacts'])->orderBy('starts_at')->limit(500)->get();
                if ($appointments->isEmpty()) {
                    return;
                }
                $done = OutboundMessage::query()->whereIn('idempotency_key', $appointments->map(fn (Appointment $a): string => $this->automaticKey($a))->all())->pluck('idempotency_key')->all();

                foreach ($appointments as $appointment) {
                    if (in_array($this->automaticKey($appointment), $done, true)) {
                        continue;
                    }
                    $message = $this->compose($appointment, manual: false);
                    $message->status === MessageStatus::Queued ? $tally['queued']++ : $tally['suppressed']++;
                }
            });
        }

        return $tally;
    }

    /** Prepara el recordatorio de una cita: en cola si puede salir, suprimido con su motivo si no. */
    public function compose(Appointment $appointment, bool $manual): OutboundMessage
    {
        $appointment->loadMissing(['patient', 'client.contacts']);
        $client = $appointment->client;
        $patient = $appointment->patient;
        $email = $client?->contacts->where('type', 'email')->sortByDesc('is_primary')->first();

        $data = [
            'branch_id' => $appointment->branch_id,
            'channel' => Channel::Email,
            'template' => self::TEMPLATE,
            'idempotency_key' => $manual ? "appointment-reminder:{$appointment->id}:manual:".Str::ulid() : $this->automaticKey($appointment),
            'client_id' => $appointment->client_id,
            'patient_id' => $appointment->patient_id,
            'subject_type' => 'appointment',
            'subject_id' => $appointment->id,
            'to_address' => $email?->normalized_value,
            'to_name' => $client?->full_name,
            'is_manual' => $manual,
        ];

        $reason = $this->unsendable($patient, $client, $email !== null);
        if ($reason !== null) {
            return $this->outbox->suppress($data, $reason);
        }

        return $this->outbox->queue([...$data, ...$this->text($appointment, (string) $client?->full_name, (string) $patient?->name)]);
    }

    /** Antes de cada intento: ¿el recordatorio sigue teniendo sentido? Devuelve el motivo para cancelarlo, o null. */
    public function guard(OutboundMessage $message): ?string
    {
        $appointment = Appointment::query()->withoutGlobalScopes()->with(['patient', 'client.contacts'])->find((string) $message->subject_id);
        if ($appointment === null || ! in_array($appointment->status, [AppointmentStatus::Pending, AppointmentStatus::Confirmed], true) || $appointment->starts_at <= CarbonImmutable::now()) {
            return 'appointment_changed';
        }
        if (! $message->is_manual && $message->idempotency_key !== $this->automaticKey($appointment)) {
            return 'appointment_changed';
        }

        return $this->unsendable($appointment->patient, $appointment->client, $message->to_address !== null);
    }

    private function unsendable(?Patient $patient, ?Client $client, bool $hasEmail): ?string
    {
        return match (true) {
            $patient === null || $patient->isDeceased() => 'patient_deceased',
            $patient->status !== Patient::STATUS_ACTIVE => 'patient_inactive',
            $client === null || $client->status !== Client::STATUS_ACTIVE => 'client_inactive',
            ! $client->operational_opt_in => 'client_opt_out',
            ! $hasEmail => 'no_email',
            default => null,
        };
    }

    private function automaticKey(Appointment $appointment): string
    {
        return "appointment-reminder:{$appointment->id}:{$appointment->starts_at->getTimestamp()}";
    }

    /**
     * @return array{subject_line: string, body: string}
     */
    private function text(Appointment $appointment, string $client, string $patient): array
    {
        $organization = DB::table('organizations')->where('id', $appointment->organization_id)->first(['legal_name', 'trade_name', 'timezone']);
        $clinic = (string) ($organization->trade_name ?? $organization->legal_name ?? 'la clínica');
        $branch = DB::table('branches')->where('id', $appointment->branch_id)->first(['name', 'address']);
        $local = $appointment->starts_at->setTimezone((string) ($organization->timezone ?? 'America/Lima'))->locale('es');
        $place = $branch === null ? $clinic : trim("{$branch->name}".($branch->address !== null && $branch->address !== '' ? " ({$branch->address})" : ''));

        return [
            'subject_line' => "Recordatorio de cita en {$clinic}",
            'body' => implode("\n\n", [
                "Hola {$client},",
                "Te recordamos la cita de {$patient} el {$local->isoFormat('dddd D [de] MMMM')} a las {$local->format('H:i')} en {$place}.",
                'Si no puedes asistir, avísanos con anticipación para reprogramarla.',
                $clinic,
            ]),
        ];
    }
}
