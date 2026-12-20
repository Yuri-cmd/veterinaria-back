<?php

namespace App\Modules\Auth\Infrastructure\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Correo de recuperación de contraseña, en español, con enlace al frontend. Sin datos clínicos.
 */
final class ResetPasswordNotification extends Notification
{
    public function __construct(public readonly string $token)
    {
        $this->locale('es');
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $url = rtrim((string) config('app.frontend_url'), '/').'/restablecer-contrasena?'.http_build_query([
            'token' => $this->token,
            'email' => $notifiable->email,
        ]);
        $minutes = (int) config('auth.passwords.users.expire');

        return (new MailMessage)
            ->subject('Restablece tu contraseña')
            ->greeting("Hola, {$notifiable->name}")
            ->line('Recibimos una solicitud para restablecer la contraseña de tu cuenta.')
            ->action('Restablecer contraseña', $url)
            ->line("El enlace vence en {$minutes} minutos y solo puede usarse una vez.")
            ->line('Si no lo solicitaste, ignora este correo: tu contraseña no cambiará.')
            ->salutation('Equipo de VMS Veterinaria');
    }
}
