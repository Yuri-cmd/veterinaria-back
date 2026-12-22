<?php

namespace App\Modules\Auth\Application\Actions;

use App\Core\Audit\SecurityEventLogger;
use App\Models\User;
use App\Modules\Auth\Application\Sessions\SessionRegistry;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Cambia la contraseña con el token del correo. El token es de un solo uso. Al cambiar la contraseña, las demás
 * sesiones abiertas dejan de valer (middleware AuthenticateSession compara la huella de la contraseña).
 */
final class ResetPassword
{
    public function __construct(
        private readonly SecurityEventLogger $security,
        private readonly SessionRegistry $sessions,
    ) {}

    /**
     * @param  array{email: string, token: string, password: string}  $data
     * @return bool falso si el enlace no es válido, venció, ya se usó o la cuenta no está activa
     */
    public function handle(array $data): bool
    {
        $user = User::query()->where('email', mb_strtolower(trim($data['email'])))->first();

        if ($user === null || ! $user->isActive()) {
            return false;
        }

        $status = Password::broker()->reset(
            ['email' => $user->email, 'token' => $data['token'], 'password' => $data['password']],
            function (User $user, string $password): void {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();

                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return false;
        }

        // Todas las sesiones abiertas dejan de valer: quien tuviera la contraseña vieja queda fuera.
        $closed = $this->sessions->revokeAll($user);

        $this->security->record('password_reset_completed', SecurityEventLogger::WARNING, $user->id, $user->organization_id, ['sessions_closed' => $closed]);

        return true;
    }
}
