<?php

namespace App\Core\Audit;

use App\Core\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Único escritor de `audit_logs`. Agrega un registro encadenado por hash a la cadena de la organización
 * (o a la cadena "platform" para acciones sin organización). Las escrituras de una misma cadena se serializan
 * con un bloqueo de fila para que dos peticiones simultáneas no produzcan el mismo número de secuencia.
 */
final class AuditLogger
{
    public const PLATFORM_CHAIN = 'platform';

    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public function record(
        string $action,
        ?string $auditableType = null,
        ?string $auditableId = null,
        ?array $old = null,
        ?array $new = null,
        ?string $reason = null,
        ?string $organizationId = null,
    ): void {
        $organizationId ??= $this->tenant->organizationId();
        $chain = $organizationId ?? self::PLATFORM_CHAIN;
        $meta = RequestMetadata::current();

        DB::transaction(function () use ($action, $auditableType, $auditableId, $old, $new, $reason, $organizationId, $chain, $meta): void {
            $now = now()->utc()->format('Y-m-d H:i:s.u');

            DB::table('audit_chain_heads')->insertOrIgnore([
                'chain' => $chain, 'last_seq' => 0, 'last_hash' => ChainHasher::GENESIS, 'updated_at' => $now,
            ]);

            $head = DB::table('audit_chain_heads')->where('chain', $chain)->lockForUpdate()->first();

            $row = [
                'chain' => $chain,
                'seq' => (int) $head->last_seq + 1,
                'organization_id' => $organizationId,
                'branch_id' => $meta['branch_id'],
                'user_id' => $meta['user_id'],
                'action' => $action,
                'auditable_type' => $auditableType,
                'auditable_id' => $auditableId,
                'old_values' => self::encode($old),
                'new_values' => self::encode($new),
                'reason' => $reason,
                'ip' => $meta['ip'],
                'user_agent' => $meta['user_agent'],
                'request_id' => $meta['request_id'],
                'occurred_at' => $now,
            ];

            $hash = ChainHasher::hash($head->last_hash, $row);

            DB::table('audit_logs')->insert([
                'id' => (string) Str::ulid(),
                ...$row,
                'prev_hash' => $head->last_hash,
                'hash' => $hash,
            ]);

            DB::table('audit_chain_heads')->where('chain', $chain)->update([
                'last_seq' => $row['seq'], 'last_hash' => $hash, 'updated_at' => $now,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>|null  $values
     */
    private static function encode(?array $values): ?string
    {
        if ($values === null || $values === []) {
            return null;
        }

        ksort($values);

        return json_encode($values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
