<?php

namespace App\Modules\Auth\Application\Mfa;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Estado entre "la contraseña es correcta" y "el segundo factor también": vive en la sesión del servidor,
 * vence en pocos minutos y no autentica por sí mismo.
 */
final class MfaPendingLogin
{
    private const KEY = 'mfa.pending';

    public function start(Request $request, User $user, bool $remember): void
    {
        $request->session()->regenerate();
        $request->session()->put(self::KEY, [
            'user_id' => $user->id,
            'remember' => $remember,
            'expires_at' => now()->addMinutes((int) config('auth.mfa_pending_minutes'))->getTimestamp(),
        ]);
    }

    /**
     * @return array{user_id: string, remember: bool, expires_at: int}|null
     */
    public function get(Request $request): ?array
    {
        $state = $request->session()->get(self::KEY);

        if (! is_array($state) || ! isset($state['user_id'], $state['expires_at']) || $state['expires_at'] < now()->getTimestamp()) {
            $this->forget($request);

            return null;
        }

        return ['user_id' => (string) $state['user_id'], 'remember' => (bool) ($state['remember'] ?? false), 'expires_at' => (int) $state['expires_at']];
    }

    public function forget(Request $request): void
    {
        $request->session()->forget(self::KEY);
    }
}
