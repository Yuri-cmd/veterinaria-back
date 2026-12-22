<?php

use App\Modules\Auth\Http\Controllers\ForgotPasswordController;
use App\Modules\Auth\Http\Controllers\LoginController;
use App\Modules\Auth\Http\Controllers\LogoutController;
use App\Modules\Auth\Http\Controllers\MeController;
use App\Modules\Auth\Http\Controllers\MfaChallengeController;
use App\Modules\Auth\Http\Controllers\MfaController;
use App\Modules\Auth\Http\Controllers\PinController;
use App\Modules\Auth\Http\Controllers\ResetPasswordController;
use App\Modules\Auth\Http\Controllers\SessionController;
use App\Modules\Auth\Http\Controllers\SessionLockController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->name('auth.')->group(function (): void {
    Route::post('login', LoginController::class)->middleware('throttle:login')->name('login');
    Route::post('mfa/challenge', MfaChallengeController::class)->middleware('throttle:mfa-challenge')->name('mfa.challenge');
    Route::post('forgot-password', ForgotPasswordController::class)->middleware('throttle:password-forgot')->name('password.email');
    Route::post('reset-password', ResetPasswordController::class)->middleware('throttle:password-reset')->name('password.update');

    Route::middleware(['auth:sanctum', 'tenant'])->group(function (): void {
        Route::post('logout', LogoutController::class)->name('logout');
        Route::get('me', MeController::class)->name('me');

        Route::get('sessions', [SessionController::class, 'index'])->name('sessions.index');
        Route::post('sessions/revoke-others', [SessionController::class, 'revokeOthers'])->middleware('throttle:session-manage')->name('sessions.revoke-others');
        Route::post('sessions/{session}/revoke', [SessionController::class, 'revoke'])->middleware('throttle:session-manage')->name('sessions.revoke');

        Route::post('lock', [SessionLockController::class, 'lock'])->name('lock');
        Route::post('unlock', [SessionLockController::class, 'unlock'])->middleware('throttle:session-unlock')->name('unlock');

        Route::prefix('pin')->name('pin.')->group(function (): void {
            Route::get('/', [PinController::class, 'show'])->name('show');
            Route::post('/', [PinController::class, 'set'])->middleware('throttle:pin-manage')->name('set');
            Route::post('remove', [PinController::class, 'remove'])->middleware('throttle:pin-manage')->name('remove');
        });

        Route::prefix('mfa')->name('mfa.')->group(function (): void {
            Route::get('/', [MfaController::class, 'show'])->name('show');
            Route::post('setup', [MfaController::class, 'setup'])->middleware('throttle:mfa-manage')->name('setup');
            Route::post('confirm', [MfaController::class, 'confirm'])->middleware('throttle:mfa-confirm')->name('confirm');
            Route::post('disable', [MfaController::class, 'disable'])->middleware('throttle:mfa-manage')->name('disable');
            Route::post('recovery-codes', [MfaController::class, 'regenerateRecoveryCodes'])->middleware('throttle:mfa-manage')->name('recovery-codes');
        });
    });
});
