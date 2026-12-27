<?php

namespace App\Core\Messaging\Contracts;

use App\Core\Messaging\Channel;
use App\Core\Messaging\Exceptions\MessagingException;
use App\Core\Messaging\Models\OutboundMessage;

/** Un proveedor entrega mensajes de un canal. El sistema nunca depende de uno en particular. */
interface MessagingProvider
{
    public function channel(): Channel;

    /**
     * Entrega el mensaje. Si el proveedor falla lanza {@see MessagingException}: reintentable si fue una caída
     * pasajera, no reintentable si el proveedor lo rechazó (por ejemplo, una dirección inválida).
     */
    public function send(OutboundMessage $message): void;
}
