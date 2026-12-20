<?php

namespace App\Core\Audit;

use App\Core\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Eventos de seguridad: inicios de sesión, bloqueos, cambios de roles y permisos, rupturas de la cadena de auditoría.
 */
final class SecurityEventLogger
{
    public const INFO = 'info';

    public const WARNING = 'warning';

    public const CRITICAL = 'critical';

    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @param  array<string, mixed>  $metadata  Nunca incluir contraseñas, tokens ni datos clínicos.
     */
    public function record(
        string $type,
        string $severity = self::INFO,
        ?string $userId = null,
        ?string $organizationId = null,
        array $metadata = [],
    ): void {
        $meta = RequestMetadata::current();

        DB::table('security_events')->insert([
            'id' => (string) Str::ulid(),
            'organization_id' => $organizationId ?? $this->tenant->organizationId(),
            'user_id' => $userId ?? $meta['user_id'],
            'type' => $type,
            'severity' => $severity,
            'ip' => $meta['ip'],
            'user_agent' => $meta['user_agent'],
            'request_id' => $meta['request_id'],
            'metadata' => $metadata === [] ? null : json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'occurred_at' => now()->utc()->format('Y-m-d H:i:s.u'),
        ]);
    }
}
