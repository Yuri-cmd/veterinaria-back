<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Core\Audit\SecurityEventLogger;
use App\Models\User;
use App\Modules\Auth\Application\Actions\RequestPasswordReset;
use App\Modules\Auth\Http\Requests\ForgotPasswordRequest;
use Illuminate\Http\JsonResponse;

final class ForgotPasswordController
{
    /**
     * Pide el enlace de recuperación. Responde siempre lo mismo (202), exista o no la cuenta, para no revelar
     * qué correos están registrados. El envío ocurre después de responder, así el tiempo tampoco lo delata.
     */
    public function __invoke(ForgotPasswordRequest $request, RequestPasswordReset $action, SecurityEventLogger $security): JsonResponse
    {
        $email = mb_strtolower(trim((string) $request->string('email')));
        $user = User::query()->where('email', $email)->first();

        // Solo la huella del correo, nunca el correo en claro.
        $security->record('password_reset_requested', userId: $user?->id, organizationId: $user?->organization_id, metadata: ['email_hash' => substr(hash('sha256', $email), 0, 16)]);

        if ($user !== null && $user->isActive()) {
            dispatch(fn () => $action->handle($user))->afterResponse();
        }

        return response()->json(['message' => 'Si el correo está registrado, recibirás un enlace para restablecer tu contraseña.'], 202);
    }
}
