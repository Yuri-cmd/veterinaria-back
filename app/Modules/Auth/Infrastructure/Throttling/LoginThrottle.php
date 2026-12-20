<?php

namespace App\Modules\Auth\Infrastructure\Throttling;

use Illuminate\Contracts\Cache\Repository;

/**
 * Bloqueo progresivo de inicio de sesión por correo + IP (C22).
 *
 * Con 5 fallos se bloquea 1 minuto; luego cada nuevo fallo alarga el bloqueo:
 * 6 → 5 min, 7 → 15 min, 8 o más → 1 hora. Un acceso correcto reinicia el contador.
 * La clave depende solo de lo que escribe quien intenta entrar, exista o no la cuenta.
 */
final class LoginThrottle
{
    private const FREE_ATTEMPTS = 4;

    /** @var array<int, int> fallos acumulados => segundos de bloqueo */
    private const LOCK_SECONDS = [5 => 60, 6 => 300, 7 => 900];

    private const MAX_LOCK_SECONDS = 3600;

    private const COUNTER_TTL_SECONDS = 86400;

    public function __construct(private readonly Repository $cache) {}

    public function secondsLocked(string $email, string $ip): int
    {
        $until = (int) $this->cache->get($this->lockKey($email, $ip), 0);

        return max(0, $until - now()->getTimestamp());
    }

    public function hit(string $email, string $ip): void
    {
        $counterKey = $this->counterKey($email, $ip);

        $this->cache->add($counterKey, 0, self::COUNTER_TTL_SECONDS);
        $failures = (int) $this->cache->increment($counterKey);

        if ($failures <= self::FREE_ATTEMPTS) {
            return;
        }

        $seconds = self::LOCK_SECONDS[$failures] ?? self::MAX_LOCK_SECONDS;
        $this->cache->put($this->lockKey($email, $ip), now()->getTimestamp() + $seconds, $seconds);
    }

    public function clear(string $email, string $ip): void
    {
        $this->cache->forget($this->counterKey($email, $ip));
        $this->cache->forget($this->lockKey($email, $ip));
    }

    private function counterKey(string $email, string $ip): string
    {
        return 'login:fails:'.$this->fingerprint($email, $ip);
    }

    private function lockKey(string $email, string $ip): string
    {
        return 'login:lock:'.$this->fingerprint($email, $ip);
    }

    private function fingerprint(string $email, string $ip): string
    {
        return hash('sha256', mb_strtolower(trim($email)).'|'.$ip);
    }
}
