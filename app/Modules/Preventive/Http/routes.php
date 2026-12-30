<?php

use App\Modules\Preventive\Http\Controllers\CatalogController;
use App\Modules\Preventive\Http\Controllers\RecordController;
use Illuminate\Support\Facades\Route;

Route::prefix('preventive')->name('preventive.')->middleware(['auth:sanctum', 'tenant'])->group(function (): void {
    Route::middleware('can:preventive.record.view')->group(function (): void {
        Route::get('products', [CatalogController::class, 'index'])->name('products.index');
        Route::get('patients/{patient}', [RecordController::class, 'show'])->name('patients.show');
        Route::get('patients/{patient}/card', [RecordController::class, 'card'])->name('patients.card');
        Route::get('due', [RecordController::class, 'due'])->name('due');
    });
    Route::middleware('can:preventive.protocol.manage')->group(function (): void {
        Route::post('products', [CatalogController::class, 'storeProduct'])->name('products.store');
        Route::patch('products/{product}', [CatalogController::class, 'updateProduct'])->name('products.update');
        Route::post('protocols', [CatalogController::class, 'storeProtocol'])->name('protocols.store');
        Route::patch('protocols/{protocol}', [CatalogController::class, 'updateProtocol'])->name('protocols.update');
    });
    Route::middleware('can:preventive.record.apply')->group(function (): void {
        Route::post('applications', [RecordController::class, 'apply'])->name('applications.store');
        Route::post('applications/{application}/void', [RecordController::class, 'void'])->name('applications.void');
        Route::post('applications/{application}/reactions', [RecordController::class, 'react'])->name('applications.react');
    });
    Route::middleware('can:preventive.schedule.manage')->group(function (): void {
        Route::post('schedules/{schedule}/confirm', [RecordController::class, 'confirm'])->name('schedules.confirm');
        Route::post('schedules/{schedule}/cancel', [RecordController::class, 'cancel'])->name('schedules.cancel');
    });
});
