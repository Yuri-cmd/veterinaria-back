<?php

use App\Modules\Organization\Http\Controllers\BranchController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'tenant'])->group(function (): void {
    Route::get('branches', [BranchController::class, 'index'])
        ->middleware('can:admin.branches.view')
        ->name('branches.index');
});
