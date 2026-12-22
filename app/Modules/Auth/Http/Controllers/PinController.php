<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Models\User;
use App\Modules\Auth\Application\Actions\RemovePin;
use App\Modules\Auth\Application\Actions\SetPin;
use App\Modules\Auth\Http\Controllers\Concerns\ConfirmsPassword;
use App\Modules\Auth\Http\Requests\ConfirmPasswordRequest;
use App\Modules\Auth\Http\Requests\SetPinRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * PIN personal de la propia cuenta. Definirlo, cambiarlo o quitarlo pide la contraseña.
 */
final class PinController
{
    use ConfirmsPassword;

    public function show(Request $request): JsonResponse
    {
        $user = $this->user($request);

        return response()->json(['data' => ['enabled' => $user->hasPin(), 'set_at' => $user->pinSetAt()?->toIso8601String()]]);
    }

    /**
     * @throws ValidationException
     */
    public function set(SetPinRequest $request, SetPin $action): JsonResponse
    {
        $user = $this->user($request);
        $this->assertPassword($user, (string) $request->string('password'));
        $action->handle($user, (string) $request->string('pin'));

        return response()->json(['data' => ['enabled' => true, 'set_at' => $user->pinSetAt()?->toIso8601String()]]);
    }

    /**
     * @throws ValidationException
     */
    public function remove(ConfirmPasswordRequest $request, RemovePin $action): JsonResponse
    {
        $user = $this->user($request);
        $this->assertPassword($user, (string) $request->string('password'));
        $action->handle($user);

        return response()->json(null, 204);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
