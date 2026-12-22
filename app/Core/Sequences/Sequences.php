<?php

namespace App\Core\Sequences;

use App\Core\Tenancy\Exceptions\TenantViolation;
use App\Core\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Correlativos sin duplicados por organización, sede (opcional), tipo y año (R8).
 *
 * La fila del numerador se bloquea con `SELECT ... FOR UPDATE`, así dos documentos simultáneos nunca reciben el
 * mismo número. Hay que pedirlo **dentro de la transacción del documento**: si el documento no se guarda, el
 * número vuelve a estar disponible y no quedan huecos. Un documento anulado conserva su número (no se reutiliza).
 */
final class Sequences
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function next(string $type, ?string $branchId = null, bool $yearly = true): SequenceNumber
    {
        $organizationId = $this->tenant->organizationId() ?? throw TenantViolation::missingContext(self::class);
        $year = $yearly ? (int) now()->year : 0;

        return DB::transaction(function () use ($organizationId, $branchId, $type, $year): SequenceNumber {
            $now = now()->utc()->format('Y-m-d H:i:s.u');
            $key = ['organization_id' => $organizationId, 'branch_key' => $branchId ?? '', 'type' => $type, 'year' => $year];

            DB::table('sequences')->insertOrIgnore([
                'id' => (string) Str::ulid(),
                'organization_id' => $organizationId,
                'branch_id' => $branchId,
                'type' => $type,
                'year' => $year,
                'last_value' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $row = DB::table('sequences')->where($key)->lockForUpdate()->first(['id', 'last_value']);
            $value = (int) $row->last_value + 1;

            DB::table('sequences')->where('id', $row->id)->update(['last_value' => $value, 'updated_at' => $now]);

            return new SequenceNumber($type, $year, $value);
        });
    }
}
