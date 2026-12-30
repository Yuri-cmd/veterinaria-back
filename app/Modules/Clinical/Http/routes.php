<?php

use App\Modules\Clinical\Http\Controllers\ClinicalFormController;
use App\Modules\Clinical\Http\Controllers\DiagnosisController;
use App\Modules\Clinical\Http\Controllers\EncounterController;
use App\Modules\Clinical\Http\Controllers\EncounterTemplateController;
use App\Modules\Clinical\Http\Controllers\PatientHistoryController;
use Illuminate\Support\Facades\Route;

Route::prefix('clinical')->name('clinical.')->middleware(['auth:sanctum', 'tenant'])->group(function (): void {
    Route::get('encounter-form', [EncounterController::class, 'form'])->middleware('can:clinical.encounter.view')->name('encounters.form');
    Route::get('encounters', [EncounterController::class, 'index'])->middleware('can:clinical.encounter.view')->name('encounters.index');
    Route::get('encounters/{encounter}', [EncounterController::class, 'show'])->middleware('can:clinical.encounter.view')->name('encounters.show');
    Route::post('encounters', [EncounterController::class, 'store'])->middleware('can:clinical.encounter.edit')->name('encounters.store');
    Route::patch('encounters/{encounter}', [EncounterController::class, 'update'])->middleware('can:clinical.encounter.edit')->name('encounters.update');
    Route::post('encounters/{encounter}/all-normal', [EncounterController::class, 'allNormal'])->middleware('can:clinical.encounter.edit')->name('encounters.all-normal');
    Route::post('encounters/{encounter}/copy-previous', [EncounterController::class, 'copyPrevious'])->middleware('can:clinical.encounter.edit')->name('encounters.copy-previous');
    Route::get('templates', [EncounterTemplateController::class, 'index'])->middleware('can:clinical.encounter.edit')->name('templates.index');
    Route::post('templates', [EncounterTemplateController::class, 'store'])->middleware('can:clinical.encounter.edit')->name('templates.store');
    Route::delete('templates/{template}', [EncounterTemplateController::class, 'destroy'])->middleware('can:clinical.encounter.edit')->name('templates.destroy');
    Route::post('encounters/{encounter}/close', [EncounterController::class, 'close'])->middleware('can:clinical.encounter.close')->name('encounters.close');
    Route::post('encounters/{encounter}/addenda', [EncounterController::class, 'addendum'])->middleware('can:clinical.addendum.create')->name('encounters.addenda');

    Route::post('encounters/{encounter}/vitals', [EncounterController::class, 'vitals'])->middleware('can:clinical.encounter.edit')->name('encounters.vitals');

    Route::middleware('can:clinical.form.manage')->group(function (): void {
        Route::get('forms', [ClinicalFormController::class, 'index'])->name('forms.index');
        Route::post('forms', [ClinicalFormController::class, 'store'])->name('forms.store');
        Route::patch('forms/{form}', [ClinicalFormController::class, 'update'])->name('forms.update');
    });

    Route::get('diagnosis-options', [DiagnosisController::class, 'options'])->middleware('can:clinical.encounter.view')->name('diagnoses.options');
    Route::get('diagnoses', [DiagnosisController::class, 'index'])->middleware('can:clinical.encounter.view')->name('diagnoses.index');
    Route::post('diagnoses', [DiagnosisController::class, 'store'])->middleware('can:clinical.diagnosis.manage')->name('diagnoses.store');
    Route::patch('diagnoses/{diagnosis}', [DiagnosisController::class, 'update'])->middleware('can:clinical.diagnosis.manage')->name('diagnoses.update');
    Route::post('encounters/{encounter}/diagnoses', [DiagnosisController::class, 'addToEncounter'])->middleware('can:clinical.encounter.edit')->name('encounters.diagnoses.store');
    Route::patch('encounters/{encounter}/diagnoses/{row}', [DiagnosisController::class, 'changeInEncounter'])->middleware('can:clinical.encounter.edit')->name('encounters.diagnoses.update');
    Route::delete('encounters/{encounter}/diagnoses/{row}', [DiagnosisController::class, 'removeFromEncounter'])->middleware('can:clinical.encounter.edit')->name('encounters.diagnoses.destroy');
    Route::get('patients/{patient}/history', [PatientHistoryController::class, 'show'])->middleware('can:clinical.encounter.view')->name('history.show');
    Route::post('patients/{patient}/history/export', [PatientHistoryController::class, 'export'])->middleware(['can:clinical.encounter.view', 'can:records.record.export'])->name('history.export');
    Route::get('patients/{patient}/problems', [DiagnosisController::class, 'problems'])->middleware('can:clinical.encounter.view')->name('problems.index');
    Route::post('problems/{problem}/resolve', [DiagnosisController::class, 'resolve'])->middleware('can:clinical.diagnosis.validate')->name('problems.resolve');
    Route::post('problems/{problem}/reopen', [DiagnosisController::class, 'reopen'])->middleware('can:clinical.diagnosis.validate')->name('problems.reopen');
});
