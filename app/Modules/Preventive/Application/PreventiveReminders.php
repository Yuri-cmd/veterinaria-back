<?php

namespace App\Modules\Preventive\Application;

use App\Core\Messaging\Channel;
use App\Core\Messaging\MessageStatus;
use App\Core\Messaging\Models\OutboundMessage;
use App\Core\Messaging\Outbox;
use App\Core\Tenancy\TenantContext;
use App\Modules\Patients\Application\ReminderEligibility;
use App\Modules\Patients\Models\PatientOwner;
use App\Modules\Preventive\Models\PreventiveSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Aviso al tutor de que se acerca un refuerzo. Uno por paciente y fecha, aunque ese día le toquen varios productos, y
 * nunca dos veces (C09). El texto no nombra el producto: no se envía información clínica por un canal sin verificar (R14).
 * Lo ya vencido no se avisa solo: el equipo lo ve en «Vacunas» y llama.
 */
final class PreventiveReminders
{
    public const TEMPLATE = 'preventive_reminder';

    public function __construct(private readonly Outbox $outbox, private readonly TenantContext $tenant) {}

    public static function key(string $patientId, string $dueOn): string
    {
        return "preventive-reminder:{$patientId}:{$dueOn}";
    }

    /**
     * Encola los avisos de todas las clínicas.
     *
     * @return array{queued: int, suppressed: int}
     */
    public function queueDue(): array
    {
        $tally = ['queued' => 0, 'suppressed' => 0];
        if (! (bool) config('messaging.preventive_reminders.enabled', true)) {
            return $tally;
        }

        foreach (DB::table('organizations')->where('status', 'active')->pluck('id') as $organizationId) {
            $this->tenant->runAs((string) $organizationId, function () use ($organizationId, &$tally): void {
                $today = $this->today((string) $organizationId);
                $pending = PreventiveSchedule::query()->where('status', 'pending')
                    ->whereBetween('due_on', [$today->toDateString(), $today->addDays((int) config('messaging.preventive_reminders.days_before', 7))->toDateString()])
                    ->with('patient')->orderBy('due_on')->orderBy('id')->get()
                    ->groupBy(fn (PreventiveSchedule $row): string => self::key($row->patient_id, $row->due_on->toDateString()));
                $done = OutboundMessage::query()->whereIn('idempotency_key', $pending->keys()->all())->pluck('idempotency_key')->flip();

                $pending->reject(fn (Collection $rows, string $key): bool => $done->has($key))->each(function (Collection $rows) use (&$tally): void {
                    $this->compose($rows->firstOrFail())->status === MessageStatus::Queued ? $tally['queued']++ : $tally['suppressed']++;
                });
            });
        }

        return $tally;
    }

    /** Antes de cada intento: ¿sigue pendiente ese refuerzo y se le puede escribir? */
    public function guard(OutboundMessage $message): ?string
    {
        $schedule = PreventiveSchedule::query()->with('patient')->find((string) $message->subject_id);
        if ($schedule === null || $schedule->due_on->toDateString() < $this->today($message->organization_id)->toDateString()) {
            return 'schedule_changed';
        }
        // Basta con que quede alguno pendiente ese día: el aviso no habla de un producto en particular.
        $stillDue = PreventiveSchedule::query()->where('patient_id', $schedule->patient_id)->where('status', 'pending')
            ->whereDate('due_on', $schedule->due_on->toDateString())->exists();
        if (! $stillDue || $message->idempotency_key !== self::key($schedule->patient_id, $schedule->due_on->toDateString())) {
            return 'schedule_changed';
        }
        $owner = $this->owner($schedule->patient_id);

        return ReminderEligibility::refusal($schedule->patient, $owner?->client, $message->to_address !== null);
    }

    private function compose(PreventiveSchedule $schedule): OutboundMessage
    {
        $patient = $schedule->patient;
        $client = $this->owner($schedule->patient_id)?->client;
        $email = $client?->contacts->where('type', 'email')->sortByDesc('is_primary')->first();
        $data = [
            'branch_id' => $schedule->branch_id,
            'channel' => Channel::Email,
            'template' => self::TEMPLATE,
            'idempotency_key' => self::key($schedule->patient_id, $schedule->due_on->toDateString()),
            'client_id' => $client?->id,
            'patient_id' => $schedule->patient_id,
            'subject_type' => 'preventive_schedule',
            'subject_id' => $schedule->id,
            'to_address' => $email?->normalized_value,
            'to_name' => $client?->full_name,
            'is_manual' => false,
        ];

        $reason = ReminderEligibility::refusal($patient, $client, $email !== null);
        if ($reason !== null) {
            return $this->outbox->suppress($data, $reason);
        }

        $organization = DB::table('organizations')->where('id', $this->tenant->organizationId())->first(['legal_name', 'trade_name']);
        $clinic = (string) ($organization->trade_name ?? $organization->legal_name ?? 'la clínica');
        $branch = (string) DB::table('branches')->where('id', $schedule->branch_id)->value('name');
        $day = $schedule->due_on->locale('es')->isoFormat('dddd D [de] MMMM');

        return $this->outbox->queue([
            ...$data,
            'subject_line' => "Se acerca el control de {$patient?->name} en {$clinic}",
            'body' => implode("\n\n", [
                "Hola {$client?->full_name},",
                "A {$patient?->name} le toca un control preventivo (vacuna o desparasitación) el {$day}.",
                'Escríbenos o llámanos para reservar la hora'.($branch === '' ? '.' : " en {$branch}."),
                $clinic,
            ]),
        ]);
    }

    private function owner(string $patientId): ?PatientOwner
    {
        return PatientOwner::query()->with('client.contacts')->where('patient_id', $patientId)->where('is_primary', true)->first();
    }

    private function today(string $organizationId): CarbonImmutable
    {
        $timezone = (string) (DB::table('organizations')->where('id', $organizationId)->value('timezone') ?? 'America/Lima');

        return CarbonImmutable::parse(CarbonImmutable::now($timezone)->toDateString(), 'UTC');
    }
}
