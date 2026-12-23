<?php

use App\Modules\Staff\Http\Controllers\CredentialController;
use App\Modules\Staff\Http\Controllers\StaffController;
use Illuminate\Support\Facades\Route;

Route::prefix('staff')->name('staff.')->middleware(['auth:sanctum', 'tenant'])->group(function (): void {
    Route::get('/', [StaffController::class, 'index'])->middleware('can:staff.staff.view')->name('index');
    Route::get('linkable-users', [StaffController::class, 'linkableUsers'])->middleware('can:staff.staff.manage')->name('linkable-users');
    Route::get('{staff}', [StaffController::class, 'show'])->middleware('can:staff.staff.view')->name('show');
    Route::post('/', [StaffController::class, 'store'])->middleware('can:staff.staff.manage')->name('store');
    Route::put('{staff}', [StaffController::class, 'update'])->middleware('can:staff.staff.manage')->name('update');
    Route::post('{staff}/offboard', [StaffController::class, 'offboard'])->middleware('can:staff.staff.manage')->name('offboard');
    Route::post('{staff}/credentials', [CredentialController::class, 'store'])->middleware('can:staff.staff.manage')->name('credentials.store');
    Route::post('{staff}/credentials/{credential}/verify', [CredentialController::class, 'verify'])
        ->middleware('can:staff.credential.verify')->name('credentials.verify');
});
