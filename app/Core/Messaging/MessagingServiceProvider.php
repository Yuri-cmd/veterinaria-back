<?php

namespace App\Core\Messaging;

use Illuminate\Support\ServiceProvider;

final class MessagingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(MessagingManager::class);
        $this->app->singleton(SendWindow::class);
        // Un solo Outbox por proceso: ahí se registran las comprobaciones previas al envío de cada plantilla.
        $this->app->singleton(Outbox::class);
    }
}
