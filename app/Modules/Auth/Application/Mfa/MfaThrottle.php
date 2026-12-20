<?php

namespace App\Modules\Auth\Application\Mfa;

use Illuminate\Contracts\Cache\Repository;

/**
 * Límite de intentos del segundo factor: 5 códigos incorrectos bloquean 5 minutos a ese usuario.
 * Un código de 6 dígitos tiene un millón de combinaciones; sin este límite se podría adivinar.
 */
final class MfaThrottle
{
    private const MAX_FAILURES = 5;

    private const LOCK_SECONDS = 300;

    public function __construct(private readonly Repository $cache) {}

    public function secondsLocked(string $userId): int
    {
        return max(0, (int) $this->cache->get($this->lockKey($userId), 0) - now()->getTimestamp());
    }

    public function hit(string $userId): void
    {
        $this->cache->add($this->failsKey($userId), 0, self::LOCK_SECONDS);

        if ((int) $this->cache->increment($this->failsKey($userId)) >= self::MAX_FAILURES) {
            $this->cache->put($this->lockKey($userId), now()->getTimestamp() + self::LOCK_SECONDS, self::LOCK_SECONDS);
            $this->cache->forget($this->failsKey($userId));
        }
    }

    public function clear(string $userId): void
    {
        $this->cache->forget($this->failsKey($userId));
        $this->cache->forget($this->lockKey($userId));
    }

    private function failsKey(string $userId): string
    {
        return "mfa:fails:{$userId}";
    }

    private function lockKey(string $userId): string
    {
        return "mfa:lock:{$userId}";
    }
}
