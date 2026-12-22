<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Core\Audit\SecurityEventLogger;
use App\Core\Http\ApiProblem;
use App\Models\User;
use App\Modules\Auth\Application\Sessions\DeviceLabel;
use App\Modules\Auth\Application\Sessions\SessionRegistry;
use App\Modules\Auth\Http\Controllers\Concerns\ConfirmsPassword;
use App\Modules\Auth\Http\Requests\ConfirmPasswordRequest;
use App\Modules\Auth\Http\Resources\UserSessionResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Sesiones abiertas de la propia cuenta: verlas y cerrar las de otros dispositivos. Cerrar pide la contraseña.
 */
final class SessionController
{
    use ConfirmsPassword;

    public function index(Request $request, SessionRegistry $registry): JsonResponse
    {
        $user = $this->user($request);
        $current = SessionRegistry::hash($request->session()->getId());

        return response()->json(['data' => $registry->listFor($user)
            ->map(fn ($row): array => (new UserSessionResource($row, $row->session_hash === $current))->resolve($request))
            ->values()
            ->all()]);
    }

    /**
     * @throws ValidationException
     * @throws ApiProblem
     */
    public function revoke(ConfirmPasswordRequest $request, string $session, SessionRegistry $registry, SecurityEventLogger $security): JsonResponse
    {
        $user = $this->user($request);
        $this->assertPassword($user, (string) $request->string('password'));

        $row = $registry->find($user, $session);

        if ($row === null) {
            throw new ApiProblem(404, 'La sesión no existe o ya se cerró.', 'session_not_found', 'Sesión no encontrada');
        }

        if ($row->session_hash === SessionRegistry::hash($request->session()->getId())) {
            throw ValidationException::withMessages(['session' => ['Esta es tu sesión actual. Para salir usa "Cerrar sesión".']]);
        }

        $device = DeviceLabel::from($row->getAttribute('user_agent') === null ? null : (string) $row->getAttribute('user_agent'));
        $registry->revoke($row);
        $security->record('session_revoked', userId: $user->id, organizationId: $user->organization_id, metadata: ['device' => $device]);

        return response()->json(null, 204);
    }

    /**
     * @throws ValidationException
     */
    public function revokeOthers(ConfirmPasswordRequest $request, SessionRegistry $registry, SecurityEventLogger $security): JsonResponse
    {
        $user = $this->user($request);
        $this->assertPassword($user, (string) $request->string('password'));

        $count = $registry->revokeOthers($user, SessionRegistry::hash($request->session()->getId()));
        $security->record('sessions_revoked', SecurityEventLogger::WARNING, $user->id, $user->organization_id, ['count' => $count]);

        return response()->json(['data' => ['revoked' => $count]]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
