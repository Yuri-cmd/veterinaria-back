<?php

use App\Modules\Staff\Http\Controllers\CredentialController;
use App\Modules\Staff\Http\Controllers\StaffController;
use App\Modules\Staff\Http\Controllers\StaffScheduleController;
use Illuminate\Support\Facades\Route;

Route::prefix('staff')->name('staff.')->middleware(['auth:sanctum', 'tenant'])->group(function (): void {
    Route::get('/', [StaffController::class, 'index'])->middleware('can:staff.staff.view')->name('index');
    Route::get('linkable-users', [StaffController::class, 'linkableUsers'])->middleware('can:staff.staff.manage')->name('linkable-users');
    Route::get('{staff}', [StaffController::class, 'show'])->middleware('can:staff.staff.view')->name('show');
    Route::post('/', [StaffController::class, 'store'])->middleware('can:staff.staff.manage')->name('store');
    Route::put('{staff}', [StaffController::class, 'update'])->middleware('can:staff.staff.manage')->name('update');
    Route::post('{staff}/offboard', [StaffController::class, 'offboard'])->middleware('can:staff.staff.manage')->name('offboard');
    Route::get('{staff}/schedule', [StaffScheduleController::class, 'show'])->middleware('can:staff.staff.view')->name('schedule.show');
    Route::put('{staff}/schedule/{branch}', [StaffScheduleController::class, 'setWeekly'])->middleware('can:staff.schedule.manage')->name('schedule.update');
    Route::post('{staff}/absences', [StaffScheduleController::class, 'storeAbsence'])->middleware('can:staff.schedule.manage')->name('absences.store');
    Route::post('{staff}/absences/{absence}/cancel', [StaffScheduleController::class, 'cancelAbsence'])->middleware('can:staff.schedule.manage')->name('absences.cancel');
    Route::post('{staff}/on-call', [StaffScheduleController::class, 'storeOnCall'])->middleware('can:staff.schedule.manage')->name('on-call.store');
    Route::post('{staff}/on-call/{onCall}/cancel', [StaffScheduleController::class, 'cancelOnCall'])->middleware('can:staff.schedule.manage')->name('on-call.cancel');
    Route::post('{staff}/credentials', [CredentialController::class, 'store'])->middleware('can:staff.staff.manage')->name('credentials.store');
    Route::post('{staff}/credentials/{credential}/verify', [CredentialController::class, 'verify'])
        ->middleware('can:staff.credential.verify')->name('credentials.verify');
});
