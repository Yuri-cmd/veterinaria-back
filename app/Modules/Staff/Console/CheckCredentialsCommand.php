<?php

namespace App\Modules\Staff\Console;

use App\Modules\Staff\Application\CredentialExpiryCheck;
use Illuminate\Console\Command;

final class CheckCredentialsCommand extends Command
{
    protected $signature = 'vms:credentials:check';

    protected $description = 'Alerta en la bandeja las colegiaturas por vencer o vencidas';

    public function handle(CredentialExpiryCheck $check): int
    {
        $this->info('Alertas revisadas: '.$check->run());

        return self::SUCCESS;
    }
}
