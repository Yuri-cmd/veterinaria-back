<?php

namespace App\Modules\Preventive\Console;

use App\Modules\Preventive\Application\PreventiveReminders;
use Illuminate\Console\Command;

/** Solo encola: la entrega la hace `vms:reminders:run`, con sus reintentos y su horario permitido. */
final class RunPreventiveRemindersCommand extends Command
{
    protected $signature = 'vms:preventive-reminders:run';

    protected $description = 'Encola los avisos de refuerzo (vacunas y desparasitaciones) que se acercan';

    public function handle(PreventiveReminders $reminders): int
    {
        $tally = $reminders->queueDue();
        $this->info("Avisos de refuerzo: {$tally['queued']} en cola, {$tally['suppressed']} suprimidos.");

        return self::SUCCESS;
    }
}
