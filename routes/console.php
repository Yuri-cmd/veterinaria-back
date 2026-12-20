<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Integridad de la bitácora de auditoría (R6, C17): si una cadena está rota deja un evento crítico.
Schedule::command('vms:audit:verify')->hourly()->withoutOverlapping()->onOneServer();
