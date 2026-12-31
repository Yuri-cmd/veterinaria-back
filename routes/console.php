<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Integridad de la bitácora de auditoría (R6, C17): si una cadena está rota deja un evento crítico.
Schedule::command('vms:audit:verify')->hourly()->withoutOverlapping()->onOneServer();

// Limpia del registro las sesiones que ya vencieron (no cierra ninguna activa).
Schedule::command('vms:credentials:check')->dailyAt('06:00')->withoutOverlapping()->onOneServer();
// Recordatorios de cita y reintentos de la bandeja de salida (fuera del registro clínico: un proveedor caído no lo bloquea).
Schedule::command('vms:reminders:run')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
// Avisos de refuerzo de vacunas y desparasitaciones (la entrega la hace el proceso anterior).
Schedule::command('vms:preventive-reminders:run')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('vms:sessions:prune')->dailyAt('03:00')->withoutOverlapping()->onOneServer();
