<?php

namespace App\Core\Messaging;

/** Canales de mensajería. Hoy solo el correo tiene proveedor; WhatsApp y SMS llegan en H06. */
enum Channel: string
{
    case Email = 'email';
    case Whatsapp = 'whatsapp';
    case Sms = 'sms';

    public function label(): string
    {
        return match ($this) {
            self::Email => 'Correo',
            self::Whatsapp => 'WhatsApp',
            self::Sms => 'SMS',
        };
    }
}
