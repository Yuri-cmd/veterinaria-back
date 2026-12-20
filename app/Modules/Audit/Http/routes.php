<?php

use App\Modules\Audit\Http\Controllers\AuditLogController;
use Illuminate\Support\Facades\Route;

Route::prefix('audit')->name('audit.')->middleware(['auth:sanctum', 'tenant', 'can:audit.log.view'])->group(function (): void {
    Route::get('logs', [AuditLogController::class, 'logs'])->name('logs');
    Route::get('actors', [AuditLogController::class, 'actors'])->name('actors');
    Route::get('security-events', [AuditLogController::class, 'securityEvents'])->name('security-events');
});
