<?php

use App\Modules\Admission\Http\Controllers\AdmissionController;
use Illuminate\Support\Facades\Route;

Route::prefix('admission')->name('admission.')->middleware(['auth:sanctum', 'tenant'])->group(function (): void {
    Route::get('scales', [AdmissionController::class, 'scales'])->middleware('can:admission.admission.view')->name('scales');
    Route::get('admissions', [AdmissionController::class, 'index'])->middleware('can:admission.admission.view')->name('admissions.index');
    Route::get('admissions/{admission}', [AdmissionController::class, 'show'])->middleware('can:admission.admission.view')->name('admissions.show');
    Route::post('admissions', [AdmissionController::class, 'store'])->middleware('can:admission.admission.manage')->name('admissions.store');
    Route::post('admissions/{admission}/triage', [AdmissionController::class, 'triage'])->middleware('can:admission.triage.perform')->name('admissions.triage');
    Route::post('admissions/{admission}/vitals', [AdmissionController::class, 'vitals'])->middleware('can:admission.triage.perform')->name('admissions.vitals');
    Route::post('admissions/{admission}/priority', [AdmissionController::class, 'priority'])->middleware('can:admission.triage.perform')->name('admissions.priority');
    Route::post('admissions/{admission}/destination', [AdmissionController::class, 'destination'])->middleware('can:admission.triage.perform')->name('admissions.destination');
    Route::post('admissions/{admission}/transition', [AdmissionController::class, 'transition'])->middleware('can:admission.admission.view')->name('admissions.transition');
});
