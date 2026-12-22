<?php

namespace App\Core\Tasks;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Emite alertas y registra su acuse de recibo (R7). Con `dedupeKey` no repite una alerta que sigue sin confirmar.
 */
final class Alerts
{
    public function raise(
        string $type,
        string $source,
        AlertSeverity $severity,
        string $title,
        Assignee $recipient,
        ?Model $subject = null,
        ?string $body = null,
        ?string $branchId = null,
        ?string $dedupeKey = null,
        bool $requiresAck = true,
        ?DateTimeInterface $expiresAt = null,
    ): Alert {
        return DB::transaction(function () use ($type, $source, $severity, $title, $recipient, $subject, $body, $branchId, $dedupeKey, $requiresAck, $expiresAt): Alert {
            if ($dedupeKey !== null) {
                $existing = Alert::query()->where('dedupe_key', $dedupeKey)->whereNull('acknowledged_at')->lockForUpdate()->first();
                if ($existing !== null) {
                    return $existing;
                }
            }

            return Alert::query()->create([
                'branch_id' => $branchId,
                'subject_type' => $subject?->getMorphClass(),
                'subject_id' => $subject === null ? null : (string) $subject->getKey(),
                'type' => $type,
                'source' => $source,
                'severity' => $severity,
                'title' => $title,
                'body' => $body,
                'recipient_user_id' => $recipient->userId,
                'recipient_role' => $recipient->role,
                'requires_ack' => $requiresAck,
                'expires_at' => $expiresAt,
                'dedupe_key' => $dedupeKey,
            ]);
        });
    }

    /** Acuse de recibo. Si la alerta era para un rol, basta con que una persona la confirme. */
    public function acknowledge(Alert $alert, string $userId): void
    {
        if ($alert->isAcknowledged()) {
            return;
        }

        $alert->acknowledged_at = now()->toImmutable();
        $alert->acknowledged_by = $userId;
        $alert->auditNextChangeAs('alert.acknowledged');
        $alert->save();
    }
}
