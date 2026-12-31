<?php

namespace App\Modules\FollowUps\Application;

use App\Core\Http\ApiProblem;
use App\Core\Messaging\Channel;
use App\Core\Messaging\MessageStatus;
use App\Core\Messaging\Models\OutboundMessage;
use App\Core\Messaging\Outbox;
use App\Core\Tenancy\TenantContext;
use App\Modules\FollowUps\Models\FollowUp;
use App\Modules\FollowUps\Models\FollowUpEvent;
use App\Modules\Patients\Application\ReminderEligibility;
use App\Modules\Patients\Models\Patient;
use App\Modules\Patients\Models\PatientOwner;
use Illuminate\Support\Facades\DB;

/**
 * Correo al titular escrito por el equipo desde un seguimiento. Se anota como «mensaje enviado», que no prueba que el
 * control se hizo.
 */
final class FollowUpMessages
{
    public const TEMPLATE = 'follow_up_message';

    private const REFUSALS = [
        'patient_deceased' => 'El paciente figura como fallecido.',
        'patient_inactive' => 'El paciente está inactivo.',
        'client_inactive' => 'El titular no está activo.',
        'client_opt_out' => 'El titular no acepta avisos.',
        'no_email' => 'El titular no tiene correo registrado. Llámalo y anota el contacto.',
    ];

    public function __construct(private readonly Outbox $outbox, private readonly TenantContext $tenant) {}

    /**
     * A quién le llegaría, o por qué no se le puede escribir.
     *
     * @return array{name: string|null, email: string|null, blocked: string|null}
     */
    public function recipient(Patient $patient): array
    {
        $client = $this->owner($patient->id)?->client;
        $email = $client?->contacts->where('type', 'email')->sortByDesc('is_primary')->first();
        $reason = ReminderEligibility::refusal($patient, $client, $email !== null);

        return ['name' => $client?->full_name, 'email' => $email?->normalized_value, 'blocked' => $reason === null ? null : self::REFUSALS[$reason]];
    }

    public function send(FollowUp $followUp, string $text, string $userId): OutboundMessage
    {
        $message = DB::transaction(function () use ($followUp, $text, $userId): OutboundMessage {
            $row = FollowUp::query()->whereKey($followUp->id)->lockForUpdate()->firstOrFail();
            if ($row->status !== 'pending') {
                throw new ApiProblem(409, 'Este seguimiento ya está cerrado.', 'follow_up_closed');
            }
            $patient = $row->patient()->firstOrFail();
            $to = $this->recipient($patient);
            if ($to['blocked'] !== null) {
                throw new ApiProblem(422, $to['blocked'], 'recipient_unavailable');
            }
            // El mismo texto dos veces en el mismo seguimiento es un doble clic o un reenvío sin querer.
            $key = "follow-up:{$row->id}:".sha1($text);
            if (OutboundMessage::query()->where('idempotency_key', $key)->exists()) {
                throw new ApiProblem(409, 'Ese mismo mensaje ya se envió en este seguimiento.', 'already_sent');
            }
            $organization = DB::table('organizations')->where('id', $this->tenant->organizationId())->first(['legal_name', 'trade_name']);
            $clinic = (string) ($organization->trade_name ?? $organization->legal_name ?? 'la clínica');

            $message = $this->outbox->queue([
                'branch_id' => $row->branch_id, 'channel' => Channel::Email, 'template' => self::TEMPLATE, 'idempotency_key' => $key,
                'client_id' => $this->owner($patient->id)?->client_id, 'patient_id' => $patient->id,
                'subject_type' => 'follow_up', 'subject_id' => $row->id,
                'to_address' => $to['email'], 'to_name' => $to['name'], 'is_manual' => true,
                'subject_line' => "Mensaje de {$clinic} sobre {$patient->name}",
                'body' => implode("\n\n", ["Hola {$to['name']},", $text, $clinic]),
            ]);
            FollowUpEvent::query()->create([
                'follow_up_id' => $row->id, 'kind' => 'message', 'channel' => 'email', 'note' => $text,
                'outbound_message_id' => $message->id, 'created_by' => $userId,
            ]);

            return $message;
        });

        // Sale ya, fuera de la transacción y sin esperar el horario permitido; si falla queda en cola y se reintenta.
        return $this->outbox->attempt($message->id, ignoreWindow: true) ?? $message;
    }

    /** Antes de cada reintento: ¿todavía se le puede escribir? */
    public function guard(OutboundMessage $message): ?string
    {
        $patient = Patient::query()->find((string) $message->patient_id);

        return ReminderEligibility::refusal($patient, $patient === null ? null : $this->owner($patient->id)?->client, $message->to_address !== null);
    }

    public static function deliveryLabel(MessageStatus $status): string
    {
        return match ($status) {
            MessageStatus::Sent => 'Enviado por correo',
            MessageStatus::Queued => 'Por enviar',
            default => 'No salió',
        };
    }

    private function owner(string $patientId): ?PatientOwner
    {
        return PatientOwner::query()->with('client.contacts')->where('patient_id', $patientId)->where('is_primary', true)->first();
    }
}
