<?php

use App\Modules\Catalog\Http\Controllers\CatalogController;
use App\Modules\Catalog\Http\Controllers\ReasonCodeController;
use App\Modules\Catalog\Http\Controllers\UbigeoController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'tenant'])->group(function (): void {
    Route::middleware('can:catalogs.catalog.view')->group(function (): void {
        Route::get('catalogs', [CatalogController::class, 'catalogs'])->name('catalogs.index');
        Route::get('catalogs/{catalog}', [CatalogController::class, 'index'])->name('catalogs.items');
        Route::get('ubigeo', [UbigeoController::class, 'index'])->name('ubigeo.index');
        Route::get('reasons', [ReasonCodeController::class, 'index'])->name('reasons.index');
    });

    Route::middleware('can:admin.catalogs.manage')->group(function (): void {
        Route::post('catalogs/{catalog}', [CatalogController::class, 'store'])->name('catalogs.store');
        Route::put('catalogs/{catalog}/{code}', [CatalogController::class, 'update'])->name('catalogs.update');
        Route::post('catalogs/{catalog}/{code}/activate', [CatalogController::class, 'activate'])->name('catalogs.activate');
        Route::post('catalogs/{catalog}/{code}/deactivate', [CatalogController::class, 'deactivate'])->name('catalogs.deactivate');
        Route::delete('catalogs/{catalog}/{code}', [CatalogController::class, 'destroy'])->name('catalogs.destroy');
    });
});
