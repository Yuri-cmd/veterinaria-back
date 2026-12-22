<?php

namespace App\Modules\Auth\Console;

use App\Modules\Auth\Application\Sessions\SessionRegistry;
use Illuminate\Console\Command;

/**
 * Borra del registro las sesiones que ya vencieron en el almacén. Solo limpia el índice; no cierra sesiones activas.
 */
final class PruneSessionsCommand extends Command
{
    protected $signature = 'vms:sessions:prune';

    protected $description = 'Borra del registro las sesiones vencidas';

    public function handle(SessionRegistry $registry): int
    {
        $deleted = $registry->prune();
        $this->info("Sesiones vencidas eliminadas del registro: {$deleted}.");

        return self::SUCCESS;
    }
}
