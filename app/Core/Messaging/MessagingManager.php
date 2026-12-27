<?php

namespace App\Core\Messaging;

use App\Core\Messaging\Contracts\MessagingProvider;
use App\Core\Messaging\Providers\MailProvider;

/**
 * Elige el proveedor de cada canal según la configuración. Agregar uno nuevo (WhatsApp, SMS) es una implementación de
 * MessagingProvider más una entrada en este match.
 */
final class MessagingManager
{
    public function for(Channel $channel): ?MessagingProvider
    {
        $driver = config("messaging.providers.{$channel->value}");
        if (! is_string($driver) || $driver === '') {
            return null;
        }

        return match ($driver) {
            'mail' => app(MailProvider::class),
            default => null,
        };
    }
}
