<?php

use App\Modules\Organization\Http\Controllers\BranchController;
use App\Modules\Organization\Http\Controllers\CalendarController;
use App\Modules\Organization\Http\Controllers\FacilityController;
use App\Modules\Organization\Http\Controllers\OrganizationPlanController;
use App\Modules\Organization\Http\Controllers\OrganizationSecurityController;
use App\Modules\Organization\Http\Controllers\PlatformOrganizationController;
use App\Modules\Organization\Http\Controllers\PlatformPlanController;
use App\Modules\Organization\Http\Controllers\SupportAccessController;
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
        Route::post('branches', [BranchController::class, 'store'])->name('branches.store');
        Route::put('branches/{branch}', [BranchController::class, 'update'])->name('branches.update');
        Route::post('branches/{branch}/areas', [FacilityController::class, 'storeArea'])->name('branches.areas.store');
        Route::put('areas/{area}', [FacilityController::class, 'updateArea'])->name('areas.update');
        Route::post('branches/{branch}/resources', [FacilityController::class, 'storeResource'])->name('branches.resources.store');
        Route::put('resources/{resource}', [FacilityController::class, 'updateResource'])->name('resources.update');
        Route::put('branches/{branch}/hours', [CalendarController::class, 'setHours'])->name('branches.hours.update');
        Route::post('holidays', [CalendarController::class, 'storeHoliday'])->name('holidays.store');
        Route::delete('holidays/{holiday}', [CalendarController::class, 'destroyHoliday'])->name('holidays.destroy');
    });

    Route::prefix('platform/support-access')->name('platform.support.')->middleware('can:platform.support.break_glass')->group(function (): void {
        Route::get('/', [SupportAccessController::class, 'current'])->name('current');
        Route::post('/', [SupportAccessController::class, 'open'])->name('open');
        Route::delete('{grant}', [SupportAccessController::class, 'close'])->name('close');
    });

    Route::middleware('can:admin.organization.manage')->group(function (): void {
        Route::get('support-access', [SupportAccessController::class, 'index'])->name('support.index');
        Route::post('support-access/{grant}/revoke', [SupportAccessController::class, 'revoke'])->name('support.revoke');
    });

    Route::prefix('platform')->name('platform.')->middleware('can:platform.plans.manage')->group(function (): void {
        Route::get('organizations', [PlatformOrganizationController::class, 'index'])->name('organizations.index');
        Route::post('organizations', [PlatformOrganizationController::class, 'store'])->middleware('can:platform.organizations.manage')->name('organizations.store');
        Route::get('plans', [PlatformPlanController::class, 'catalog'])->name('plans.index');
        Route::get('organizations/{organization}/plan', [PlatformPlanController::class, 'show'])->name('organizations.plan.show');
        Route::put('organizations/{organization}/plan', [PlatformPlanController::class, 'setPlan'])->name('organizations.plan.update');
        Route::put('organizations/{organization}/features', [PlatformPlanController::class, 'setFeature'])->name('organizations.features.update');
    });

    Route::get('organization/plan', [OrganizationPlanController::class, 'show'])
        ->middleware('can:admin.organization.view')
        ->name('organization.plan.show');
    Route::put('organization/security', [OrganizationSecurityController::class, 'update'])
        ->middleware('can:admin.organization.manage')
        ->name('organization.security.update');
});
