<?php

namespace Database\Seeders;

use App\Core\Tasks\Alerts;
use App\Core\Tasks\AlertSeverity;
use App\Core\Tasks\Assignee;
use App\Core\Tasks\TaskPriority;
use App\Core\Tasks\Tasks;
use App\Core\Tenancy\TenantContext;
use App\Models\User;
use App\Modules\Organization\Models\Organization;
use Illuminate\Database\Seeder;

/**
 * Tareas y alertas de ejemplo para ver la bandeja en desarrollo. Solo en local y sin duplicar (usa claves): se
 * puede correr varias veces. Los textos dicen "(ejemplo)" para no confundirlos con datos reales.
 */
class DemoInboxSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $organization = Organization::query()->where('ruc', '20123456786')->first();
        $vet = User::query()->where('email', 'vet@vms.test')->first();
        if ($organization === null || $vet === null) {
            return;
        }

        app(TenantContext::class)->runAs($organization->id, function () use ($vet): void {
            $tasks = app(Tasks::class);
            $alerts = app(Alerts::class);

            $tasks->open('demo.lab_review', 'Revisar hemograma de Max (ejemplo)', Assignee::user($vet->id), priority: TaskPriority::High, dueAt: now()->addHours(3), description: 'Resultado listo en laboratorio.', dedupeKey: 'demo:lab-review');
            $tasks->open('demo.consent', 'Firmar consentimiento de cirugía de Luna (ejemplo)', Assignee::role('veterinarian'), priority: TaskPriority::Urgent, dueAt: now()->subHour(), dedupeKey: 'demo:consent');
            $tasks->open('demo.callback', 'Llamar al tutor de Rocky para control (ejemplo)', Assignee::role('receptionist'), dueAt: now()->addDay(), dedupeKey: 'demo:callback');
            $tasks->open('demo.credential', 'Renovar colegiatura CMVP (ejemplo)', Assignee::role('clinic_admin'), priority: TaskPriority::Low, dueAt: now()->addDays(20), dedupeKey: 'demo:credential');

            $alerts->raise('demo.critical_result', 'laboratorio', AlertSeverity::Critical, 'Potasio crítico en Kira (ejemplo)', Assignee::role('veterinarian'), body: 'Valor fuera de rango: avisar al veterinario tratante.', dedupeKey: 'demo:critical');
            $alerts->raise('demo.stock', 'farmacia', AlertSeverity::Warning, 'Stock bajo de vacuna antirrábica (ejemplo)', Assignee::role('clinic_admin'), dedupeKey: 'demo:stock');
            $alerts->raise('demo.info', 'sistema', AlertSeverity::Info, 'Mañana es feriado: revisa la agenda (ejemplo)', Assignee::role('receptionist'), requiresAck: false, expiresAt: now()->addDays(2), dedupeKey: 'demo:holiday');
        });
    }
}
