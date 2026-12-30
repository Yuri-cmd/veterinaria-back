<?php

use App\Modules\Imports\Http\Controllers\ImportController;
use Illuminate\Support\Facades\Route;

Route::prefix('imports')->name('imports.')->middleware(['auth:sanctum', 'tenant', 'can:imports.data.manage'])->group(function (): void {
    Route::get('types', [ImportController::class, 'types'])->name('types');
    Route::get('/', [ImportController::class, 'index'])->name('index');
    Route::post('preview', [ImportController::class, 'preview'])->name('preview');
    Route::post('/', [ImportController::class, 'store'])->name('store');
    Route::post('{batch}/revert', [ImportController::class, 'revert'])->name('revert');
});
