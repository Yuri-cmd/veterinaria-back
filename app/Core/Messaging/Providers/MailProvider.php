<?php

namespace App\Core\Messaging\Providers;

use App\Core\Messaging\Channel;
use App\Core\Messaging\Contracts\MessagingProvider;
use App\Core\Messaging\Exceptions\MessagingException;
use App\Core\Messaging\Models\OutboundMessage;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Mail\Message;
use Throwable;

/** Correo por el mailer de Laravel (en local, Mailpit). */
final class MailProvider implements MessagingProvider
{
    public function __construct(private readonly Mailer $mailer) {}

    public function channel(): Channel
    {
        return Channel::Email;
    }

    public function send(OutboundMessage $message): void
    {
        if ($message->to_address === null || $message->to_address === '') {
            throw MessagingException::rejected('El mensaje no tiene dirección de correo.');
        }

        try {
            $this->mailer->raw((string) $message->body, function (Message $mail) use ($message): void {
                $mail->to($message->to_address, $message->to_name)->subject((string) $message->subject_line);
            });
        } catch (Throwable $error) {
            // Una caída del servidor de correo es pasajera: se reintenta.
            throw MessagingException::unavailable('El servidor de correo no respondió.', $error);
        }
    }
}
