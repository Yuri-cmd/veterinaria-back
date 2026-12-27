<?php

namespace App\Core\Messaging;

use App\Core\Messaging\Exceptions\MessagingException;
use App\Core\Messaging\Models\OutboundMessage;
use App\Core\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Bandeja de salida: registra los mensajes y los entrega con reintentos. Un proveedor caído nunca bloquea el registro
 * clínico (C10): el mensaje queda en cola y se reintenta con espera creciente; agotados los intentos pasa a «fallido»
 * y queda a la vista. Reintentar o correr dos veces el mismo proceso nunca lo envía dos veces (C09).
 */
final class Outbox
{
    /** @var array<string, Closure(OutboundMessage): ?string> */
    private array $guards = [];

    public function __construct(
        private readonly MessagingManager $providers,
        private readonly SendWindow $window,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * Antes de cada intento se vuelve a preguntar si el mensaje sigue teniendo sentido (la cita se canceló, el paciente
     * falleció…). Devuelve el motivo para no enviarlo, o null si puede salir.
     *
     * @param  Closure(OutboundMessage): ?string  $check
     */
    public function guard(string $template, Closure $check): void
    {
        $this->guards[$template] = $check;
    }

    /**
     * Encola un mensaje. Con la misma `idempotency_key` devuelve el que ya existe en vez de crear otro.
     *
     * @param  array<string, mixed>  $data
     */
    public function queue(array $data): OutboundMessage
    {
        return $this->create([...$data, 'status' => MessageStatus::Queued]);
    }

    /**
     * Deja constancia de un mensaje que no debe salir y por qué.
     *
     * @param  array<string, mixed>  $data
     */
    public function suppress(array $data, string $reason): OutboundMessage
    {
        return $this->create([...$data, 'status' => MessageStatus::Suppressed, 'suppression_reason' => $reason]);
    }

    /**
     * Intenta entregar un mensaje pendiente. Con `$ignoreWindow` (envío manual) no espera al horario permitido.
     */
    public function attempt(string $id, bool $ignoreWindow = false): ?OutboundMessage
    {
        return DB::transaction(function () use ($id, $ignoreWindow): ?OutboundMessage {
            $message = OutboundMessage::query()->withoutGlobalScopes()->whereKey($id)->lockForUpdate()->first();
            if ($message === null || $message->status !== MessageStatus::Queued) {
                return $message;
            }

            return $this->tenant->runAs($message->organization_id, fn (): OutboundMessage => $this->deliver($message, $ignoreWindow));
        });
    }

    /**
     * Entrega los pendientes cuya hora ya llegó.
     *
     * @return array{sent: int, failed: int, retry: int, held: int}
     */
    public function dispatchDue(int $limit = 100): array
    {
        $tally = ['sent' => 0, 'failed' => 0, 'retry' => 0, 'held' => 0];
        $ids = OutboundMessage::query()->withoutGlobalScopes()->where('status', MessageStatus::Queued->value)
            ->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->orderBy('created_at')->limit($limit)->pluck('id');

        foreach ($ids as $id) {
            try {
                $result = $this->attempt((string) $id);
            } catch (Throwable $error) {
                report($error);
                $tally['failed']++;

                continue;
            }
            match ($result?->status) {
                MessageStatus::Sent => $tally['sent']++,
                MessageStatus::Failed => $tally['failed']++,
                MessageStatus::Queued => $result->attempts > 0 ? $tally['retry']++ : $tally['held']++,
                default => null,
            };
        }

        return $tally;
    }

    private function deliver(OutboundMessage $message, bool $ignoreWindow): OutboundMessage
    {
        $reason = isset($this->guards[$message->template]) ? ($this->guards[$message->template])($message) : null;
        if ($reason !== null) {
            return $this->finish($message, MessageStatus::Cancelled, ['suppression_reason' => $reason]);
        }

        $now = CarbonImmutable::now();
        $timezone = (string) (DB::table('organizations')->where('id', $message->organization_id)->value('timezone') ?? 'America/Lima');
        if (! $ignoreWindow && ! $this->window->allows($now, $timezone)) {
            return $this->finish($message, MessageStatus::Queued, ['next_attempt_at' => $this->window->nextStart($now, $timezone)]);
        }

        $provider = $this->providers->for($message->channel);
        if ($provider === null) {
            return $this->finish($message, MessageStatus::Suppressed, ['suppression_reason' => 'no_provider']);
        }

        $attempts = $message->attempts + 1;
        try {
            $provider->send($message);
        } catch (MessagingException $error) {
            $backoff = (array) config('messaging.backoff_minutes', [5, 30, 120]);
            if ($error->retryable && $attempts < (int) config('messaging.max_attempts', 3)) {
                $wait = (int) ($backoff[min($attempts - 1, count($backoff) - 1)] ?? 5);

                return $this->finish($message, MessageStatus::Queued, ['attempts' => $attempts, 'last_error' => $error->getMessage(), 'next_attempt_at' => $now->addMinutes($wait)]);
            }

            return $this->finish($message, MessageStatus::Failed, ['attempts' => $attempts, 'last_error' => $error->getMessage(), 'next_attempt_at' => null]);
        }

        return $this->finish($message, MessageStatus::Sent, ['attempts' => $attempts, 'sent_at' => $now, 'last_error' => null, 'next_attempt_at' => null]);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function finish(OutboundMessage $message, MessageStatus $status, array $changes): OutboundMessage
    {
        $message->fill([...$changes, 'status' => $status])->save();

        return $message;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function create(array $data): OutboundMessage
    {
        $message = new OutboundMessage([...$data, 'created_by' => $data['created_by'] ?? Auth::id()]);
        try {
            DB::transaction(fn () => $message->save());
        } catch (UniqueConstraintViolationException) {
            return OutboundMessage::query()->where('idempotency_key', (string) $data['idempotency_key'])->firstOrFail();
        }

        return $message;
    }
}
