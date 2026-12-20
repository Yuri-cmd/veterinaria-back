<?php

namespace App\Core\Audit;

use App\Core\Tenancy\Exceptions\TenantViolation;
use App\Core\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Registro de accesos a información sensible: lecturas de historia clínica, descargas y exportaciones (§31).
 * Los módulos clínicos lo invocan al exponer ese tipo de datos.
 */
final class AccessLogger
{
    public const VIEW = 'view';

    public const DOWNLOAD = 'download';

    public const EXPORT = 'export';

    public function __construct(private readonly TenantContext $tenant) {}

    public function record(string $action, string $resourceType, string $resourceId, ?string $reason = null): void
    {
        $organizationId = $this->tenant->organizationId()
            ?? throw TenantViolation::missingContext('AccessLog');
        $meta = RequestMetadata::current();

        DB::table('access_logs')->insert([
            'id' => (string) Str::ulid(),
            'organization_id' => $organizationId,
            'branch_id' => $meta['branch_id'],
            'user_id' => $meta['user_id'],
            'action' => $action,
            'resource_type' => $resourceType,
            'resource_id' => $resourceId,
            'reason' => $reason,
            'ip' => $meta['ip'],
            'user_agent' => $meta['user_agent'],
            'request_id' => $meta['request_id'],
            'occurred_at' => now()->utc()->format('Y-m-d H:i:s.u'),
        ]);
    }
}
