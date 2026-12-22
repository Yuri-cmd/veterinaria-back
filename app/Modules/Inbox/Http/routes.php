<?php

use App\Modules\Inbox\Http\Controllers\InboxAlertController;
use App\Modules\Inbox\Http\Controllers\InboxController;
use App\Modules\Inbox\Http\Controllers\InboxTaskController;
use Illuminate\Support\Facades\Route;

Route::prefix('inbox')->name('inbox.')->middleware(['auth:sanctum', 'tenant', 'can:tasks.inbox.view'])->group(function (): void {
    Route::get('summary', [InboxController::class, 'summary'])->name('summary');
    Route::get('tasks', [InboxController::class, 'tasks'])->name('tasks');
    Route::get('alerts', [InboxController::class, 'alerts'])->name('alerts');
    Route::post('tasks/{task}/start', [InboxTaskController::class, 'start'])->name('tasks.start');
    Route::post('tasks/{task}/complete', [InboxTaskController::class, 'complete'])->name('tasks.complete');
    Route::post('tasks/{task}/cancel', [InboxTaskController::class, 'cancel'])->name('tasks.cancel');
    Route::post('alerts/{alert}/acknowledge', [InboxAlertController::class, 'acknowledge'])->name('alerts.acknowledge');
});
