<?php

use App\Modules\Organization\Http\Controllers\BranchController;
use App\Modules\Organization\Http\Controllers\CalendarController;
use App\Modules\Organization\Http\Controllers\FacilityController;
use App\Modules\Organization\Http\Controllers\OrganizationSecurityController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'tenant'])->group(function (): void {
    Route::get('branches', [BranchController::class, 'index'])
        ->middleware('can:admin.branches.view')
        ->name('branches.index');

    Route::middleware('can:admin.branches.view')->group(function (): void {
        Route::get('facility-types', [FacilityController::class, 'types'])->name('facility-types');
        Route::get('branches/{branch}/areas', [FacilityController::class, 'areas'])->name('branches.areas.index');
        Route::get('branches/{branch}/resources', [FacilityController::class, 'resources'])->name('branches.resources.index');
        Route::get('branches/{branch}/hours', [CalendarController::class, 'hours'])->name('branches.hours.index');
        Route::get('branches/{branch}/calendar', [CalendarController::class, 'day'])->name('branches.calendar');
        Route::get('holidays', [CalendarController::class, 'holidays'])->name('holidays.index');
    });

    Route::middleware('can:admin.branches.manage')->group(function (): void {
        Route::post('branches/{branch}/areas', [FacilityController::class, 'storeArea'])->name('branches.areas.store');
        Route::put('areas/{area}', [FacilityController::class, 'updateArea'])->name('areas.update');
        Route::post('branches/{branch}/resources', [FacilityController::class, 'storeResource'])->name('branches.resources.store');
        Route::put('resources/{resource}', [FacilityController::class, 'updateResource'])->name('resources.update');
        Route::put('branches/{branch}/hours', [CalendarController::class, 'setHours'])->name('branches.hours.update');
        Route::post('holidays', [CalendarController::class, 'storeHoliday'])->name('holidays.store');
        Route::delete('holidays/{holiday}', [CalendarController::class, 'destroyHoliday'])->name('holidays.destroy');
    });

    Route::put('organization/security', [OrganizationSecurityController::class, 'update'])
        ->middleware('can:admin.organization.manage')
        ->name('organization.security.update');
});
