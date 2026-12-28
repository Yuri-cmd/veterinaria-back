<?php

use App\Modules\Patients\Http\Controllers\IdentityVerificationController;
use App\Modules\Patients\Http\Controllers\PatientAlertController;
use App\Modules\Patients\Http\Controllers\PatientBackgroundController;
use App\Modules\Patients\Http\Controllers\PatientController;
use App\Modules\Patients\Http\Controllers\PatientGuardianController;
use Illuminate\Support\Facades\Route;

Route::prefix('patients')->name('patients.')->middleware(['auth:sanctum', 'tenant'])->group(function (): void {
    Route::get('/', [PatientController::class, 'index'])->middleware('can:patients.patient.view')->name('index');
    Route::get('{patient}', [PatientController::class, 'show'])->middleware('can:patients.patient.view')->name('show');
    Route::post('/', [PatientController::class, 'store'])->middleware('can:patients.patient.create')->name('store');
    Route::post('provisional', [PatientController::class, 'storeProvisional'])->middleware('can:patients.patient.create')->name('provisional.store');
    Route::put('{patient}', [PatientController::class, 'update'])->middleware('can:patients.patient.update')->name('update');
    Route::get('{patient}/emergency-summary', [PatientController::class, 'emergencySummary'])->middleware('can:patients.patient.view')->name('emergency-summary');
    Route::post('{patient}/weights', [PatientController::class, 'addWeight'])->middleware('can:patients.patient.update')->name('weights.store');
    Route::post('{patient}/death', [PatientController::class, 'registerDeath'])->middleware('can:patients.patient.update')->name('death.store');
    // Antecedentes y alergias: información clínica con permisos propios.
    Route::get('{patient}/background', [PatientBackgroundController::class, 'index'])->middleware('can:patients.background.view')->name('background.index');
    Route::post('{patient}/history', [PatientBackgroundController::class, 'storeHistory'])->middleware('can:patients.background.manage')->name('history.store');
    Route::put('{patient}/history/{item}', [PatientBackgroundController::class, 'updateHistory'])->middleware('can:patients.background.manage')->name('history.update');
    Route::post('{patient}/history/{item}/confirm', [PatientBackgroundController::class, 'confirmHistory'])->middleware('can:patients.background.confirm')->name('history.confirm');
    Route::post('{patient}/allergies', [PatientBackgroundController::class, 'storeAllergy'])->middleware('can:patients.background.manage')->name('allergies.store');
    Route::put('{patient}/allergies/{allergy}', [PatientBackgroundController::class, 'updateAllergy'])->middleware('can:patients.background.manage')->name('allergies.update');
    Route::post('{patient}/allergies/{allergy}/confirm', [PatientBackgroundController::class, 'confirmAllergy'])->middleware('can:patients.background.confirm')->name('allergies.confirm');
    // Alertas: las manuales (riesgo de manejo, restricción) las ve todo quien ve al paciente; las clínicas, quien ve antecedentes.
    Route::get('{patient}/alerts', [PatientAlertController::class, 'index'])->middleware('can:patients.patient.view')->name('alerts.index');
    Route::get('{patient}/alerts/manage', [PatientAlertController::class, 'manage'])->middleware('can:patients.alert.manage')->name('alerts.manage');
    Route::post('{patient}/alerts', [PatientAlertController::class, 'store'])->middleware('can:patients.alert.manage')->name('alerts.store');
    Route::put('{patient}/alerts/{alert}', [PatientAlertController::class, 'update'])->middleware('can:patients.alert.manage')->name('alerts.update');
    // Responsables alternos: quién más puede recoger, recibir información o resultados, o autorizar procedimientos.
    Route::post('{patient}/guardians', [PatientGuardianController::class, 'store'])->middleware('can:patients.patient.update')->name('guardians.store');
    Route::put('{patient}/guardians/{client}', [PatientGuardianController::class, 'update'])->middleware('can:patients.patient.update')->name('guardians.update');
    Route::post('{patient}/guardians/{client}/end', [PatientGuardianController::class, 'end'])->middleware('can:patients.patient.update')->name('guardians.end');
    // Verificación de identidad antes de dar información (R14): se registra quién pidió qué y cómo se comprobó.
    Route::get('{patient}/verifications', [IdentityVerificationController::class, 'index'])->middleware('can:patients.patient.view')->name('verifications.index');
    Route::post('{patient}/verifications', [IdentityVerificationController::class, 'store'])->middleware('can:patients.verification.record')->name('verifications.store');
    Route::post('{patient}/reverse-death', [PatientController::class, 'reverseDeath'])->middleware('can:patients.patient.reverse_death')->name('death.reverse');
});
