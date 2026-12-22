<?php

namespace App\Core\Features;

use App\Core\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Asigna una edición a una organización y ajusta módulos y límites. Lo que deja de incluirse pasa a solo lectura
 * (no se borra). También permite activar o desactivar un módulo puntual fuera del plan.
 */
final class ApplyPlan
{
    public function __construct(private readonly AuditLogger $audit, private readonly Features $features) {}

    public function handle(string $organizationId, string $plan): void
    {
        $definition = FeatureCatalog::PLANS[$plan] ?? throw ValidationException::withMessages(['plan' => ['Ese plan no existe.']]);

        DB::transaction(function () use ($organizationId, $plan, $definition): void {
            $before = $this->snapshot($organizationId);
            DB::table('organizations')->where('id', $organizationId)->update(['plan' => $plan, ...$definition['limits']]);

            DB::table('organization_features')->where('organization_id', $organizationId)
                ->whereNotIn('feature', $definition['features'])->update(['enabled' => false, 'updated_at' => now()]);
            foreach ($definition['features'] as $feature) {
                $this->upsert($organizationId, $feature, true);
            }

            $this->audit->record('organization.plan.changed', 'organization', $organizationId, $before, $this->snapshot($organizationId), null, $organizationId);
        });
        $this->features->forget($organizationId);
    }

    public function setFeature(string $organizationId, string $feature, bool $enabled): void
    {
        if (! FeatureCatalog::exists($feature)) {
            throw ValidationException::withMessages(['feature' => ['Ese módulo no existe.']]);
        }

        DB::transaction(function () use ($organizationId, $feature, $enabled): void {
            $before = $this->snapshot($organizationId);
            $this->upsert($organizationId, $feature, $enabled);
            $this->audit->record('organization.feature.changed', 'organization', $organizationId, $before, $this->snapshot($organizationId), null, $organizationId);
        });
        $this->features->forget($organizationId);
    }

    private function upsert(string $organizationId, string $feature, bool $enabled): void
    {
        $now = now();
        DB::table('organization_features')->upsert(
            [['organization_id' => $organizationId, 'feature' => $feature, 'enabled' => $enabled, 'created_at' => $now, 'updated_at' => $now]],
            ['organization_id', 'feature'],
            ['enabled', 'updated_at'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(string $organizationId): array
    {
        $organization = DB::table('organizations')->where('id', $organizationId)->first(['plan', 'max_branches', 'max_users', 'storage_quota_mb']);

        return [
            ...(array) $organization,
            'features' => DB::table('organization_features')->where('organization_id', $organizationId)->orderBy('feature')->pluck('enabled', 'feature')->map(fn ($on): bool => (bool) $on)->all(),
        ];
    }
}
