<?php

namespace App\Modules\Auth\Application\Sessions;

use App\Models\User;
use App\Modules\Auth\Models\UserSession;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Session\SessionManager;
use Illuminate\Session\Store;
use Illuminate\Support\Str;

/**
 * Índice de las sesiones abiertas de cada usuario, para mostrarlas y revocarlas. Revocar destruye la sesión real
 * en el almacén (Redis), de modo que el dispositivo queda fuera en su siguiente petición.
 */
final class SessionRegistry
{
    public function __construct(private readonly SessionManager $sessions) {}

    public static function hash(string $sessionId): string
    {
        return hash('sha256', $sessionId);
    }

    /**
     * Registra la sesión actual si aún no existe y refresca su última actividad (como máximo una vez por minuto).
     */
    public function touch(Request $request, User $user): void
    {
        $now = now();
        $hash = self::hash($request->session()->getId());
        $row = UserSession::query()->where('session_hash', $hash)->first();

        if ($row !== null && $row->user_id !== $user->id) {
            $row->delete();
            $row = null;
        }

        if ($row === null) {
            try {
                UserSession::query()->create([
                    'user_id' => $user->id,
                    'session_hash' => $hash,
                    'session_token' => $request->session()->getId(),
                    'ip_address' => $request->ip(),
                    'user_agent' => $this->agent($request),
                    'created_at' => $now,
                    'last_seen_at' => $now,
                ]);
            } catch (UniqueConstraintViolationException) {
                // Dos peticiones simultáneas registraron la misma sesión: basta con la primera.
            }

            return;
        }

        if ($now->getTimestamp() - $row->lastSeenAt()->getTimestamp() >= (int) config('auth.session_touch_seconds', 60)) {
            $row->forceFill(['last_seen_at' => $now, 'ip_address' => $request->ip(), 'user_agent' => $this->agent($request)])->save();
        }
    }

    /**
     * @return Collection<int, UserSession>
     */
    public function listFor(User $user): Collection
    {
        return UserSession::query()->where('user_id', $user->id)->orderByDesc('last_seen_at')->get();
    }

    public function find(User $user, string $id): ?UserSession
    {
        return UserSession::query()->where('user_id', $user->id)->whereKey($id)->first();
    }

    /**
     * Destruye la sesión real y borra su registro.
     */
    public function revoke(UserSession $row): void
    {
        $this->destroy($row);
        $row->delete();
    }

    /**
     * Cierra todas las sesiones del usuario salvo la indicada. Devuelve cuántas cerró.
     */
    public function revokeOthers(User $user, string $currentHash): int
    {
        return $this->revokeWhere($user, $currentHash);
    }

    /**
     * Cierra todas las sesiones del usuario (p. ej. tras cambiar su contraseña).
     */
    public function revokeAll(User $user): int
    {
        return $this->revokeWhere($user, null);
    }

    public function forgetCurrent(Request $request): void
    {
        UserSession::query()->where('session_hash', self::hash($request->session()->getId()))->delete();
    }

    /**
     * Borra los registros de sesiones que ya no existen en el almacén (vencieron) o son muy antiguos.
     */
    public function prune(): int
    {
        $store = $this->store();
        $deleted = 0;
        $cutoff = now()->subMinutes((int) config('session.lifetime', 120));

        UserSession::query()->where('last_seen_at', '<', $cutoff)->orderBy('id')->chunkById(200, function ($rows) use ($store, &$deleted): void {
            foreach ($rows as $row) {
                $gone = $store->getHandler()->read($row->sessionId()) === '';
                $ancient = $row->lastSeenAt()->lt(now()->subDays(30));

                if ($gone || $ancient) {
                    $row->delete();
                    $deleted++;
                }
            }
        });

        return $deleted;
    }

    private function revokeWhere(User $user, ?string $exceptHash): int
    {
        $query = UserSession::query()->where('user_id', $user->id);

        if ($exceptHash !== null) {
            $query->where('session_hash', '!=', $exceptHash);
        }

        $count = 0;

        foreach ($query->get() as $row) {
            $this->revoke($row);
            $count++;
        }

        return $count;
    }

    private function destroy(UserSession $row): void
    {
        $id = $row->sessionId();

        if ($id !== '') {
            $this->store()->getHandler()->destroy($id);
        }
    }

    private function store(): Store
    {
        $store = $this->sessions->driver();
        assert($store instanceof Store);

        return $store;
    }

    private function agent(Request $request): ?string
    {
        $agent = $request->userAgent();

        return $agent === null ? null : Str::limit($agent, 250, '');
    }
}
