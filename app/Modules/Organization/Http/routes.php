<?php

use App\Modules\Organization\Http\Controllers\BranchController;
use App\Modules\Organization\Http\Controllers\OrganizationSecurityController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'tenant'])->group(function (): void {
    Route::get('branches', [BranchController::class, 'index'])
        ->middleware('can:admin.branches.view')
        ->name('branches.index');

    Route::put('organization/security', [OrganizationSecurityController::class, 'update'])
        ->middleware('can:admin.organization.manage')
        ->name('organization.security.update');
});
