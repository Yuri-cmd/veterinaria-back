<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Core\Audit\SecurityEventLogger;
use App\Models\User;
use App\Modules\Auth\Application\Actions\UnlockSession;
use App\Modules\Auth\Application\Sessions\SessionLock;
use App\Modules\Auth\Http\Requests\UnlockRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Bloqueo manual de la pantalla (estaciones compartidas) y su desbloqueo con PIN o contraseña.
 */
final class SessionLockController
{
    public function lock(Request $request, SessionLock $lock, SecurityEventLogger $security): JsonResponse
    {
        $user = $this->user($request);
        $lock->lock($request->session());
        $security->record('session_locked', userId: $user->id, organizationId: $user->organization_id, metadata: ['reason' => 'manual']);

        return response()->json(null, 204);
    }

    /**
     * @throws ValidationException
     * @throws HttpException
     */
    public function unlock(UnlockRequest $request, UnlockSession $action): JsonResponse
    {
        $method = $action->handle(
            $this->user($request),
            $request->session(),
            $request->filled('pin') ? (string) $request->string('pin') : null,
            $request->filled('password') ? (string) $request->string('password') : null,
        );

        return response()->json(['data' => ['method' => $method]]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
