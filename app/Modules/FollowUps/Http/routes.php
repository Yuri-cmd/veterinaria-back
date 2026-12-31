<?php

use App\Modules\FollowUps\Http\Controllers\FollowUpController;
use Illuminate\Support\Facades\Route;

Route::prefix('follow-ups')->name('follow-ups.')->middleware(['auth:sanctum', 'tenant'])->group(function (): void {
    Route::middleware('can:followup.record.view')->group(function (): void {
        Route::get('/', [FollowUpController::class, 'index'])->name('index');
        Route::get('{followUp}', [FollowUpController::class, 'show'])->name('show');
    });
    Route::middleware('can:followup.record.manage')->group(function (): void {
        Route::post('/', [FollowUpController::class, 'store'])->name('store');
        Route::post('{followUp}/message', [FollowUpController::class, 'message'])->middleware('throttle:30,1')->name('message');
        Route::post('{followUp}/events', [FollowUpController::class, 'record'])->name('record');
        Route::post('{followUp}/reschedule', [FollowUpController::class, 'reschedule'])->name('reschedule');
        Route::post('{followUp}/close', [FollowUpController::class, 'close'])->name('close');
    });
});
