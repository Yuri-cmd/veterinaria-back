<?php

namespace App\Modules\Staff\Application;

use App\Core\Tasks\Alerts;
use App\Core\Tasks\AlertSeverity;
use App\Core\Tasks\Assignee;
use App\Core\Tenancy\TenantContext;
use App\Modules\Staff\Models\Credential;

/**
 * Avisa por la bandeja (R7) las colegiaturas verificadas que vencen pronto o ya vencieron: a la administración de la
 * clínica y al propio titular si tiene usuario. Es idempotente: no repite una alerta sin confirmar.
 */
final class CredentialExpiryCheck
{
    public const WARNING_DAYS = 30;

    public function __construct(private readonly Alerts $alerts, private readonly TenantContext $tenant) {}

    public function run(): int
    {
        $raised = 0;
        $limit = now()->startOfDay()->addDays(self::WARNING_DAYS)->toDateString();

        $credentials = Credential::query()->withoutGlobalScopes()->with(['staff' => fn ($query) => $query->withoutGlobalScopes()])
            ->where('status', Credential::STATUS_VERIFIED)
            ->whereNotNull('expires_at')
            ->whereDate('expires_at', '<=', $limit)
            ->get();

        foreach ($credentials as $credential) {
            if (! $credential->staff->isActive() || $credential->expires_at === null) {
                continue;
            }
            $expired = $credential->isExpired();
            $date = $credential->expires_at->format('d/m/Y');
            $title = $expired
                ? "Colegiatura vencida: {$credential->staff->full_name}"
                : "Colegiatura por vencer: {$credential->staff->full_name}";
            $body = $expired
                ? "La colegiatura CMVP {$credential->number} venció el {$date}. Sin una vigente no puede prescribir, diagnosticar ni firmar."
                : "La colegiatura CMVP {$credential->number} vence el {$date}. Pide la renovación a tiempo.";
            $state = $expired ? 'expired' : 'expiring';

            $this->tenant->runAs($credential->organization_id, function () use ($credential, $expired, $title, $body, $state, &$raised): void {
                $recipients = [Assignee::role('clinic_admin')];
                if ($credential->staff->user_id !== null) {
                    $recipients[] = Assignee::user($credential->staff->user_id);
                }
                foreach ($recipients as $index => $recipient) {
                    $this->alerts->raise(
                        type: 'credential.'.$state,
                        source: 'staff',
                        severity: $expired ? AlertSeverity::Critical : AlertSeverity::Warning,
                        title: $title,
                        recipient: $recipient,
                        subject: $credential,
                        body: $body,
                        dedupeKey: "credential:{$credential->id}:{$state}:{$index}",
                    );
                    $raised++;
                }
            });
        }

        return $raised;
    }
}
