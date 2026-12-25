<?php

use App\Modules\Patients\Http\Controllers\PatientController;
use Illuminate\Support\Facades\Route;

Route::prefix('patients')->name('patients.')->middleware(['auth:sanctum', 'tenant'])->group(function (): void {
    Route::get('/', [PatientController::class, 'index'])->middleware('can:patients.patient.view')->name('index');
    Route::get('{patient}', [PatientController::class, 'show'])->middleware('can:patients.patient.view')->name('show');
    Route::post('/', [PatientController::class, 'store'])->middleware('can:patients.patient.create')->name('store');
    Route::put('{patient}', [PatientController::class, 'update'])->middleware('can:patients.patient.update')->name('update');
    Route::post('{patient}/weights', [PatientController::class, 'addWeight'])->middleware('can:patients.patient.update')->name('weights.store');
    Route::post('{patient}/death', [PatientController::class, 'registerDeath'])->middleware('can:patients.patient.update')->name('death.store');
    Route::post('{patient}/reverse-death', [PatientController::class, 'reverseDeath'])->middleware('can:patients.patient.reverse_death')->name('death.reverse');
});
