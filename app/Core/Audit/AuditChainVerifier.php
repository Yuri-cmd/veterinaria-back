<?php

namespace App\Core\Audit;

use Illuminate\Support\Facades\DB;

/**
 * Recorre las cadenas de la bitácora desde la base de datos y comprueba su integridad.
 */
final class AuditChainVerifier
{
    public function verifyChain(string $chain): ChainVerification
    {
        $head = DB::table('audit_chain_heads')->where('chain', $chain)->first();

        $rows = DB::table('audit_logs')
            ->where('chain', $chain)
            ->orderBy('seq')
            ->cursor()
            ->map(fn (object $row): array => (array) $row);

        return ChainHasher::verify(
            $rows,
            $head === null ? null : ['last_seq' => (int) $head->last_seq, 'last_hash' => (string) $head->last_hash],
        );
    }

    /**
     * @return array<string, ChainVerification> resultado por cadena
     */
    public function verifyAll(): array
    {
        $results = [];

        $chains = DB::table('audit_chain_heads')->pluck('chain')
            ->merge(DB::table('audit_logs')->distinct()->pluck('chain'))
            ->unique();

        foreach ($chains as $chain) {
            $results[(string) $chain] = $this->verifyChain((string) $chain);
        }

        return $results;
    }
}
