<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Models\User;
use App\Modules\Auth\Application\Actions\BeginMfaSetup;
use App\Modules\Auth\Application\Actions\ConfirmMfaSetup;
use App\Modules\Auth\Application\Actions\DisableMfa;
use App\Modules\Auth\Application\Actions\RegenerateRecoveryCodes;
use App\Modules\Auth\Application\Mfa\MfaPolicy;
use App\Modules\Auth\Application\Mfa\MfaVerifier;
use App\Modules\Auth\Domain\Exceptions\InvalidMfaCode;
use App\Modules\Auth\Http\Requests\MfaCodeRequest;
use App\Modules\Auth\Http\Requests\MfaPasswordAndCodeRequest;
use App\Modules\Auth\Http\Requests\MfaPasswordRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Administración de la verificación en dos pasos del propio usuario. Las operaciones sensibles piden la
 * contraseña (y el código) otra vez, para que una sesión ajena abierta no pueda cambiar el segundo factor.
 */
final class MfaController
{
    public function show(Request $request, MfaPolicy $policy, MfaVerifier $verifier): JsonResponse
    {
        $user = $this->user($request);

        return response()->json(['data' => [
            'enabled' => $user->hasMfaEnabled(),
            'required' => $policy->isRequired($user),
            'enabled_at' => $user->mfaEnabledAt()?->toIso8601String(),
            'recovery_codes_remaining' => $user->hasMfaEnabled() ? $verifier->remainingRecoveryCodes($user) : null,
        ]]);
    }

    public function setup(MfaPasswordRequest $request, BeginMfaSetup $action): JsonResponse
    {
        $user = $this->user($request);
        $this->assertPassword($user, (string) $request->string('password'));

        return response()->json(['data' => $action->handle($user)]);
    }

    public function confirm(MfaCodeRequest $request, ConfirmMfaSetup $action): JsonResponse
    {
        try {
            $codes = $action->handle($this->user($request), (string) $request->string('code'));
        } catch (InvalidMfaCode) {
            throw ValidationException::withMessages(['code' => ['El código no es correcto.']]);
        }

        return response()->json(['data' => ['recovery_codes' => $codes]]);
    }

    public function disable(MfaPasswordAndCodeRequest $request, DisableMfa $action): JsonResponse
    {
        $user = $this->user($request);
        $this->assertPassword($user, (string) $request->string('password'));

        try {
            $action->handle($user, (string) $request->string('code'));
        } catch (InvalidMfaCode) {
            throw ValidationException::withMessages(['code' => ['El código no es correcto.']]);
        }

        return response()->json(null, 204);
    }

    public function regenerateRecoveryCodes(MfaPasswordAndCodeRequest $request, RegenerateRecoveryCodes $action): JsonResponse
    {
        $user = $this->user($request);
        $this->assertPassword($user, (string) $request->string('password'));

        try {
            $codes = $action->handle($user, (string) $request->string('code'));
        } catch (InvalidMfaCode) {
            throw ValidationException::withMessages(['code' => ['El código no es correcto.']]);
        }

        return response()->json(['data' => ['recovery_codes' => $codes]]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }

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
