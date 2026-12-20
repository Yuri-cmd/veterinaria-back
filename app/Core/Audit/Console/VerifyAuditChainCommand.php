<?php

namespace App\Core\Audit\Console;

use App\Core\Audit\AuditChainVerifier;
use App\Core\Audit\SecurityEventLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Verificación programada de la cadena de hash de la bitácora (R6, C17).
 * Si una cadena está rota registra un evento crítico y termina con error para que lo vea el monitoreo.
 */
final class VerifyAuditChainCommand extends Command
{
    protected $signature = 'vms:audit:verify {--chain= : Verifica solo esta cadena (id de organización o "platform")}';

    protected $description = 'Verifica la integridad de la cadena de hash de la bitácora de auditoría';

    public function handle(AuditChainVerifier $verifier, SecurityEventLogger $events): int
    {
        $chain = $this->option('chain');
        $results = is_string($chain) && $chain !== ''
            ? [$chain => $verifier->verifyChain($chain)]
            : $verifier->verifyAll();

        $failed = 0;

        foreach ($results as $name => $result) {
            if ($result->ok) {
                $this->line("OK     {$name} ({$result->checked} registros)");

                continue;
            }

            $failed++;
            $this->error("ROTA   {$name}: registro {$result->brokenAtSeq} — {$result->reason}");
            Log::critical('Cadena de auditoría rota', ['chain' => $name, 'seq' => $result->brokenAtSeq, 'reason' => $result->reason]);
            $events->record(
                'audit_chain_broken',
                SecurityEventLogger::CRITICAL,
                organizationId: $name === 'platform' ? null : $name,
                metadata: ['chain' => $name, 'seq' => $result->brokenAtSeq, 'reason' => $result->reason],
            );
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
