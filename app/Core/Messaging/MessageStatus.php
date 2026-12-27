<?php

namespace App\Core\Messaging;

/** Estado de un mensaje en la bandeja de salida. «Enviado» es que el proveedor lo aceptó, no que el cliente lo leyó. */
enum MessageStatus: string
{
    case Queued = 'queued';
    case Sent = 'sent';
    case Failed = 'failed';
    case Suppressed = 'suppressed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Pendiente',
            self::Sent => 'Enviado',
            self::Failed => 'No se pudo enviar',
            self::Suppressed => 'No se envió',
            self::Cancelled => 'Cancelado',
        };
    }
}
