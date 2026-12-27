<?php

namespace App\Modules\Scheduling\Http\Controllers;

use App\Core\Http\ApiProblem;
use App\Core\Messaging\Models\OutboundMessage;
use App\Core\Messaging\Outbox;
use App\Http\Controllers\Controller;
use App\Modules\Scheduling\Application\Reminders\AppointmentReminders;
use App\Modules\Scheduling\Domain\AppointmentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

/** Recordatorios de una cita: qué se envió, qué no y por qué, y el envío manual. */
class AppointmentReminderController extends Controller
{
    private const REASONS = [
        'patient_deceased' => 'El paciente está registrado como fallecido.',
        'patient_inactive' => 'El paciente está inactivo.',
        'client_inactive' => 'El tutor está inactivo.',
        'client_opt_out' => 'El tutor no acepta avisos.',
        'no_email' => 'El tutor no tiene un correo registrado.',
        'appointment_changed' => 'La cita cambió o se canceló antes del envío.',
        'no_provider' => 'No hay un proveedor configurado para este canal.',
    ];

    public function index(string $appointment): JsonResponse
    {
        $model = AppointmentController::find($appointment);

        return response()->json(['data' => $this->messages($model->id)->map(fn (OutboundMessage $message): array => $this->shape($message))->all()]);
    }

    public function store(string $appointment, AppointmentReminders $reminders, Outbox $outbox): JsonResponse
    {
        $model = AppointmentController::find($appointment);
        if (! in_array($model->status, [AppointmentStatus::Pending, AppointmentStatus::Confirmed], true) || $model->starts_at <= CarbonImmutable::now()) {
            throw new ApiProblem(409, 'Solo se envía recordatorio de una cita pendiente o confirmada que aún no empieza.', 'invalid_state');
        }

        $message = $reminders->compose($model, manual: true);
        // El envío manual sale ya, sin esperar el horario permitido; si falla queda en cola y se reintenta.
        $message = $outbox->attempt($message->id, ignoreWindow: true) ?? $message;

        return response()->json(['data' => $this->shape($message)], 201);
    }

    /**
     * @return Collection<int, OutboundMessage>
     */
    private function messages(string $appointmentId): Collection
    {
        return OutboundMessage::query()->where('subject_type', 'appointment')->where('subject_id', $appointmentId)->orderByDesc('created_at')->limit(20)->get();
    }

    /**
     * @return array<string, mixed>
     */
    private function shape(OutboundMessage $message): array
    {
        $reason = $message->suppression_reason !== null ? (self::REASONS[$message->suppression_reason] ?? 'No se envió.') : null;
        if ($reason === null && $message->last_error !== null) {
            $reason = $message->last_error;
        }

        return [
            'id' => $message->id,
            'channel' => $message->channel->value,
            'channel_label' => $message->channel->label(),
            'status' => $message->status->value,
            'status_label' => $message->status->label(),
            'reason' => $reason,
            'to' => $this->mask($message->to_address),
            'is_manual' => $message->is_manual,
            'attempts' => $message->attempts,
            'sent_at' => $message->sent_at?->toIso8601String(),
            'next_attempt_at' => $message->next_attempt_at?->toIso8601String(),
            'created_at' => $message->created_at?->toIso8601String(),
        ];
    }

    /** `ana.torres@correo.com` → `a***@correo.com`: quien ve la cita no necesita ver el correo completo. */
    private function mask(?string $address): ?string
    {
        if ($address === null || ! str_contains($address, '@')) {
            return null;
        }
        [$user, $domain] = explode('@', $address, 2);

        return mb_substr($user, 0, 1).'***@'.$domain;
    }
}
