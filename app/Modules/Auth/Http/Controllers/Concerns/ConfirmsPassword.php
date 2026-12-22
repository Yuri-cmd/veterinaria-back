<?php

namespace App\Modules\Auth\Http\Controllers\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Operaciones sensibles sobre la propia cuenta: se pide la contraseña otra vez para que una sesión ajena abierta
 * no pueda cambiar la seguridad de la cuenta.
 */
trait ConfirmsPassword
{
    /**
     * @throws ValidationException
     */
    private function assertPassword(User $user, string $password): void
    {
        if (! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['password' => ['La contraseña no es correcta.']]);
        }
    }
}
