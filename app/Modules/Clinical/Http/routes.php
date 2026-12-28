<?php

use App\Modules\Clinical\Http\Controllers\EncounterController;
use Illuminate\Support\Facades\Route;

Route::prefix('clinical')->name('clinical.')->middleware(['auth:sanctum', 'tenant'])->group(function (): void {
    Route::get('encounter-form', [EncounterController::class, 'form'])->middleware('can:clinical.encounter.view')->name('encounters.form');
    Route::get('encounters', [EncounterController::class, 'index'])->middleware('can:clinical.encounter.view')->name('encounters.index');
    Route::get('encounters/{encounter}', [EncounterController::class, 'show'])->middleware('can:clinical.encounter.view')->name('encounters.show');
    Route::post('encounters', [EncounterController::class, 'store'])->middleware('can:clinical.encounter.edit')->name('encounters.store');
    Route::patch('encounters/{encounter}', [EncounterController::class, 'update'])->middleware('can:clinical.encounter.edit')->name('encounters.update');
    Route::post('encounters/{encounter}/all-normal', [EncounterController::class, 'allNormal'])->middleware('can:clinical.encounter.edit')->name('encounters.all-normal');
    Route::post('encounters/{encounter}/close', [EncounterController::class, 'close'])->middleware('can:clinical.encounter.close')->name('encounters.close');
    Route::post('encounters/{encounter}/addenda', [EncounterController::class, 'addendum'])->middleware('can:clinical.addendum.create')->name('encounters.addenda');
});
