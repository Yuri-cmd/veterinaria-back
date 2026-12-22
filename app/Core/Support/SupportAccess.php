<?php

namespace App\Core\Support;

use App\Core\Audit\AuditLogger;
use App\Core\Audit\SecurityEventLogger;
use App\Core\Http\ApiProblem;
use App\Core\Tasks\Alerts;
use App\Core\Tasks\AlertSeverity;
use App\Core\Tasks\Assignee;
use App\Core\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Acceso de emergencia del personal de la plataforma a una clínica (R6, §34): motivo obligatorio, duración corta,
 * solo lectura, aviso inmediato a la administración de la clínica y auditoría completa. La clínica puede revocarlo.
 */
final class SupportAccess
{
    public const DEFAULT_MINUTES = 60;

    public const MAX_MINUTES = 120;

    /** @var array<string, SupportAccessGrant|null> memoria por petición */
    private array $active = [];

    public function __construct(
        private readonly SecurityEventLogger $security,
        private readonly AuditLogger $audit,
        private readonly Alerts $alerts,
        private readonly TenantContext $tenant,
    ) {}

    /** Permiso vigente del usuario, si lo hay. */
    public function activeFor(User $user): ?SupportAccessGrant
    {
        if (! $user->is_platform_admin) {
            return null;
        }

        return $this->active[$user->id] ??= SupportAccessGrant::query()
            ->where('user_id', $user->id)->whereNull('revoked_at')->where('expires_at', '>', now())
            ->latest('expires_at')->first();
    }

    public function grant(User $user, string $organizationId, string $reason, int $minutes = self::DEFAULT_MINUTES): SupportAccessGrant
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 15) {
            throw ValidationException::withMessages(['reason' => ['Explica el motivo con al menos 15 caracteres: queda a la vista de la clínica.']]);
        }
        if (! DB::table('organizations')->where('id', $organizationId)->exists()) {
            throw ValidationException::withMessages(['organization_id' => ['Esa clínica no existe.']]);
        }
        if ($this->activeFor($user) !== null) {
            throw new ApiProblem(409, 'Ya tienes un acceso de soporte vigente. Revócalo antes de abrir otro.', 'support_access_active', 'Acceso ya vigente');
        }
        $minutes = max(5, min(self::MAX_MINUTES, $minutes));

        $grant = DB::transaction(function () use ($user, $organizationId, $reason, $minutes): SupportAccessGrant {
            $grant = SupportAccessGrant::query()->create([
                'user_id' => $user->id, 'organization_id' => $organizationId, 'reason' => $reason, 'expires_at' => now()->addMinutes($minutes),
            ]);
            $this->audit->record('support_access.granted', 'support_access', $grant->id, null, [
                'user_id' => $user->id, 'minutes' => $minutes, 'expires_at' => $grant->expires_at->toIso8601ZuluString(),
            ], $reason, $organizationId);
            $this->security->record('support_access_granted', SecurityEventLogger::CRITICAL, $user->id, $organizationId, ['grant_id' => $grant->id, 'minutes' => $minutes]);

            return $grant;
        });
        unset($this->active[$user->id]);

        $this->notify($grant, $user, $minutes);

        return $grant;
    }

    public function revoke(SupportAccessGrant $grant, User $actor): void
    {
        if (! $grant->isActive()) {
            return;
        }
        DB::transaction(function () use ($grant, $actor): void {
            $grant->revoked_at = now()->toImmutable();
            $grant->revoked_by = $actor->id;
            $grant->save();
            $this->audit->record('support_access.revoked', 'support_access', $grant->id, null, ['revoked_by' => $actor->id], null, $grant->organization_id);
            $this->security->record('support_access_revoked', SecurityEventLogger::WARNING, $actor->id, $grant->organization_id, ['grant_id' => $grant->id, 'support_user_id' => $grant->user_id]);
        });
        unset($this->active[$grant->user_id]);
    }

    /** Aviso crítico en la bandeja de la administración: la clínica se entera de quién entró y por qué. */
    private function notify(SupportAccessGrant $grant, User $user, int $minutes): void
    {
        $this->tenant->runAs($grant->organization_id, function () use ($grant, $user, $minutes): void {
            $this->alerts->raise(
                type: 'support_access.granted',
                source: 'platform',
                severity: AlertSeverity::Critical,
                title: 'Soporte de la plataforma accedió a tu clínica',
                recipient: Assignee::role('clinic_admin'),
                body: "{$user->name} abrió un acceso de solo lectura por {$minutes} minutos. Motivo: {$grant->reason}. Puedes revocarlo desde Seguridad.",
                dedupeKey: "support_access:{$grant->id}",
            );
        });
    }
}
