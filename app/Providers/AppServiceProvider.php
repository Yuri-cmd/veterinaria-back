<?php

namespace App\Providers;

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
