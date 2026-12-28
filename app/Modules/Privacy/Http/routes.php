<?php

use App\Modules\Privacy\Http\Controllers\PrivacyRequestController;
use Illuminate\Support\Facades\Route;

Route::prefix('privacy-requests')->name('privacy-requests.')->middleware(['auth:sanctum', 'tenant'])->group(function (): void {
    Route::get('types', [PrivacyRequestController::class, 'types'])->middleware('can:privacy.request.view')->name('types');
    Route::get('/', [PrivacyRequestController::class, 'index'])->middleware('can:privacy.request.view')->name('index');
    Route::get('{privacyRequest}', [PrivacyRequestController::class, 'show'])->middleware('can:privacy.request.view')->name('show');
    Route::post('/', [PrivacyRequestController::class, 'store'])->middleware('can:privacy.request.manage')->name('store');
    Route::post('{privacyRequest}/status', [PrivacyRequestController::class, 'transition'])->middleware('can:privacy.request.manage')->name('transition');
});
