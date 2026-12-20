<?php

namespace App\Core\Ai;

use App\Core\Ai\Contracts\AiProvider;
use Illuminate\Support\ServiceProvider;

final class AiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AiManager::class);
        $this->app->bind(AiProvider::class, fn ($app): AiProvider => $app->make(AiManager::class)->driver());
    }
}
