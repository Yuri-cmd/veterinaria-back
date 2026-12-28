<?php

use App\Modules\Clients\Http\Controllers\ClientController;
use Illuminate\Support\Facades\Route;

Route::prefix('clients')->name('clients.')->middleware(['auth:sanctum', 'tenant'])->group(function (): void {
    Route::get('/', [ClientController::class, 'index'])->middleware('can:clients.client.view')->name('index');
    Route::post('duplicate-check', [ClientController::class, 'duplicates'])->middleware('can:clients.client.create')->name('duplicates');
    Route::get('{client}', [ClientController::class, 'show'])->middleware('can:clients.client.view')->name('show');
    Route::get('{client}/history', [ClientController::class, 'history'])->middleware('can:clients.client.view')->name('history');
    Route::post('/', [ClientController::class, 'store'])->middleware('can:clients.client.create')->name('store');
    Route::put('{client}', [ClientController::class, 'update'])->middleware('can:clients.client.update')->name('update');
});
