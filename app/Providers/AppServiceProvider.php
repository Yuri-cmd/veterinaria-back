<?php

namespace App\Providers;

use Illuminate\Auth\AuthManager;
use Illuminate\Auth\SessionGuard;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->registerBlueprintMacros();
        $this->limitRememberDuration();
    }

    /**
     * "Mantener sesión iniciada" dura lo que indique auth.remember_minutes (14 días por defecto),
     * no los 400 días que trae Laravel.
     */
    private function limitRememberDuration(): void
    {
        $this->app->afterResolving('auth', function (AuthManager $auth): void {
            $guard = $auth->guard('web');

            if ($guard instanceof SessionGuard) {
                $guard->setRememberDuration((int) config('auth.remember_minutes'));
            }
        });
    }

    /**
     * Convención del proyecto (ADR-0005): fechas en UTC con DATETIME(6), nunca TIMESTAMP
     * (TIMESTAMP deja de funcionar en 2038 y aplica conversiones de zona horaria implícitas).
     */
    private function registerBlueprintMacros(): void
    {
        Blueprint::macro('timestampsUtc', function (): void {
            /** @var Blueprint $this */
            $this->dateTime('created_at', 6)->nullable();
            $this->dateTime('updated_at', 6)->nullable();
        });
    }
}
