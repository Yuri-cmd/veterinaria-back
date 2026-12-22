<?php

namespace App\Core\Features;

use App\Core\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Qué módulos tiene la organización activa. Un módulo contratado y luego desactivado queda en solo lectura: sus
 * datos no se borran (R5). Uno que nunca se contrató no existe para la clínica.
 */
final class Features
{
    public const ACTIVE = 'active';

    public const READ_ONLY = 'read_only';

    public const NONE = 'none';

    /** @var array<string, array<string, bool>> caché por organización durante la petición */
    private array $cache = [];

    public function __construct(private readonly TenantContext $tenant) {}

    public function status(string $feature, ?string $organizationId = null): string
    {
        $organizationId ??= $this->tenant->organizationId();
        if ($organizationId === null) {
            return self::NONE;
        }
        $rows = $this->rows($organizationId);
        if (! array_key_exists($feature, $rows)) {
            return self::NONE;
        }

        return $rows[$feature] ? self::ACTIVE : self::READ_ONLY;
    }

    public function enabled(string $feature, ?string $organizationId = null): bool
    {
        return $this->status($feature, $organizationId) === self::ACTIVE;
    }

    /**
     * @return array{enabled: list<string>, read_only: list<string>}
     */
    public function summary(string $organizationId): array
    {
        $rows = $this->rows($organizationId);

        return [
            'enabled' => array_keys(array_filter($rows)),
            'read_only' => array_keys(array_filter($rows, fn (bool $on): bool => ! $on)),
        ];
    }

    public function forget(string $organizationId): void
    {
        unset($this->cache[$organizationId]);
    }

    /**
     * @return array<string, bool>
     */
    private function rows(string $organizationId): array
    {
        return $this->cache[$organizationId] ??= DB::table('organization_features')
            ->where('organization_id', $organizationId)
            ->orderBy('feature')
            ->pluck('enabled', 'feature')
            ->map(fn ($enabled): bool => (bool) $enabled)
            ->all();
    }
}
