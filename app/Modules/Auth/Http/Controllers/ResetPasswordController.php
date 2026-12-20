<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Modules\Auth\Application\Actions\ResetPassword;
use App\Modules\Auth\Http\Requests\ResetPasswordRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

final class ResetPasswordController
{
    /**
     * Cambia la contraseña con el token del correo. Un enlace inválido, vencido o usado responde igual.
     *
     * @throws ValidationException
     */
    public function __invoke(ResetPasswordRequest $request, ResetPassword $action): JsonResponse
    {
        $done = $action->handle([
            'email' => (string) $request->string('email'),
            'token' => (string) $request->string('token'),
            'password' => (string) $request->string('password'),
        ]);

        if (! $done) {
            throw ValidationException::withMessages(['token' => ['El enlace no es válido o venció. Solicita uno nuevo.']]);
        }

        return response()->json(['message' => 'Tu contraseña se actualizó. Ya puedes iniciar sesión.']);
    }
}
