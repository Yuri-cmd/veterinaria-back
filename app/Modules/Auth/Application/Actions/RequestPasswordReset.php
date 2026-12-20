<?php

namespace App\Modules\Auth\Application\Actions;

use App\Models\User;
use Illuminate\Support\Facades\Password;

/**
 * Envía el enlace para restablecer la contraseña. El enlace vence (config auth.passwords.users.expire),
 * es de un solo uso y el broker evita reenviarlo más de una vez por minuto al mismo usuario.
 */
final class RequestPasswordReset
{
    public function handle(User $user): void
    {
        Password::broker()->sendResetLink(['email' => $user->email]);
    }
}
