<?php

namespace App\Modules\Scheduling\Console;

use App\Core\Messaging\Outbox;
use App\Modules\Scheduling\Application\Reminders\AppointmentReminders;
use Illuminate\Console\Command;

final class RunRemindersCommand extends Command
{
    protected $signature = 'vms:reminders:run';

    protected $description = 'Encola los recordatorios de cita que tocan y entrega los mensajes pendientes de la bandeja de salida';

    public function handle(AppointmentReminders $reminders, Outbox $outbox): int
    {
        $queued = $reminders->queueDue();
        $sent = $outbox->dispatchDue();

        $this->info("Recordatorios: {$queued['queued']} en cola, {$queued['suppressed']} suprimidos. Envío: {$sent['sent']} enviados, {$sent['retry']} a reintentar, {$sent['failed']} fallidos, {$sent['held']} esperando el horario permitido.");

        return self::SUCCESS;
    }
}
