<?php

use App\Modules\Pharmacy\Http\Controllers\AdverseReactionController;
use App\Modules\Pharmacy\Http\Controllers\ContraindicationController;
use App\Modules\Pharmacy\Http\Controllers\MedicationController;
use App\Modules\Pharmacy\Http\Controllers\PrescriptionController;
use App\Modules\Pharmacy\Http\Controllers\TreatmentController;
use App\Modules\Pharmacy\Http\Controllers\TreatmentPlanController;
use Illuminate\Support\Facades\Route;

Route::prefix('pharmacy')->name('pharmacy.')->middleware(['auth:sanctum', 'tenant'])->group(function (): void {
    Route::get('dosage-options', [MedicationController::class, 'options'])->middleware('can:clinical.encounter.view')->name('dosage.options');
    Route::get('dose-context', [MedicationController::class, 'doseContext'])->middleware('can:clinical.encounter.view')->name('dose.context');
    Route::get('medications', [MedicationController::class, 'index'])->middleware('can:clinical.encounter.view')->name('medications.index');
    Route::post('medications', [MedicationController::class, 'store'])->middleware('can:pharmacy.medication.manage')->name('medications.store');
    Route::patch('medications/{medication}', [MedicationController::class, 'update'])->middleware('can:pharmacy.medication.manage')->name('medications.update');

    Route::put('medications/{medication}/dose-limits', [MedicationController::class, 'limits'])->middleware('can:pharmacy.medication.manage')->name('medications.limits');

    Route::middleware('can:pharmacy.medication.manage')->group(function (): void {
        Route::get('contraindications', [ContraindicationController::class, 'index'])->name('contraindications.index');
        Route::post('contraindications', [ContraindicationController::class, 'store'])->name('contraindications.store');
        Route::patch('contraindications/{contraindication}', [ContraindicationController::class, 'update'])->name('contraindications.update');
        Route::delete('contraindications/{contraindication}', [ContraindicationController::class, 'destroy'])->name('contraindications.destroy');
    });

    Route::get('reactions', [AdverseReactionController::class, 'index'])->middleware('can:clinical.encounter.view')->name('reactions.index');
    Route::post('reactions', [AdverseReactionController::class, 'store'])->middleware('can:clinical.medication.administer')->name('reactions.store');
    Route::post('reactions/{reaction}/void', [AdverseReactionController::class, 'void'])->middleware('can:clinical.medication.administer')->name('reactions.void');

    Route::get('treatment-plans', [TreatmentPlanController::class, 'index'])->middleware('can:clinical.encounter.view')->name('plans.index');
    Route::post('treatment-plans', [TreatmentPlanController::class, 'store'])->middleware('can:pharmacy.prescription.issue')->name('plans.store');
    Route::patch('treatment-plans/{plan}', [TreatmentPlanController::class, 'update'])->middleware('can:pharmacy.prescription.issue')->name('plans.update');
    Route::post('treatment-plans/{plan}/status', [TreatmentPlanController::class, 'status'])->middleware('can:pharmacy.prescription.issue')->name('plans.status');
    Route::post('treatment-plans/{plan}/follow-ups', [TreatmentPlanController::class, 'followUp'])->middleware('can:clinical.medication.administer')->name('plans.follow_up');

    Route::get('prescriptions', [PrescriptionController::class, 'index'])->middleware('can:clinical.encounter.view')->name('prescriptions.index');
    Route::get('prescriptions/{prescription}', [PrescriptionController::class, 'show'])->middleware('can:clinical.encounter.view')->name('prescriptions.show');
    Route::post('prescriptions', [PrescriptionController::class, 'store'])->middleware('can:pharmacy.prescription.issue')->name('prescriptions.store');
    Route::patch('prescriptions/{prescription}', [PrescriptionController::class, 'update'])->middleware('can:pharmacy.prescription.issue')->name('prescriptions.update');
    Route::delete('prescriptions/{prescription}', [PrescriptionController::class, 'destroy'])->middleware('can:pharmacy.prescription.issue')->name('prescriptions.destroy');
    Route::post('prescriptions/{prescription}/issue', [PrescriptionController::class, 'issue'])->middleware('can:pharmacy.prescription.issue')->name('prescriptions.issue');
    Route::post('prescriptions/{prescription}/revise', [PrescriptionController::class, 'revise'])->middleware('can:pharmacy.prescription.modify')->name('prescriptions.revise');
    Route::post('prescriptions/{prescription}/void', [PrescriptionController::class, 'void'])->middleware('can:pharmacy.prescription.void')->name('prescriptions.void');

    Route::get('prescriptions/{prescription}/treatment', [TreatmentController::class, 'show'])->middleware('can:clinical.encounter.view')->name('treatment.show');
    Route::post('prescriptions/{prescription}/dispensations', [TreatmentController::class, 'dispense'])->middleware('can:pharmacy.dispensation.record')->name('treatment.dispense');
    Route::post('prescriptions/{prescription}/administrations', [TreatmentController::class, 'administer'])->middleware('can:clinical.medication.administer')->name('treatment.administer');
    Route::post('dispensations/{dispensation}/void', [TreatmentController::class, 'voidDispensation'])->middleware('can:pharmacy.dispensation.record')->name('treatment.void-dispensation');
    Route::post('administrations/{administration}/void', [TreatmentController::class, 'voidAdministration'])->middleware('can:clinical.medication.administer')->name('treatment.void');
});
