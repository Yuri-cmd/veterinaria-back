<?php

namespace App\Modules\Auth\Application\Pin;

use Illuminate\Contracts\Cache\Repository;

/**
 * Límite de intentos del PIN: 5 errores bloquean 15 minutos el uso del PIN de ese usuario. Un PIN de 6 dígitos
 * tiene un millón de combinaciones; sin este límite se podría adivinar. La contraseña sigue sirviendo para desbloquear.
 */
final class PinThrottle
{
    private const MAX_FAILURES = 5;

    private const LOCK_SECONDS = 900;

    public function __construct(private readonly Repository $cache) {}

    public function secondsLocked(string $userId): int
    {
        return max(0, (int) $this->cache->get($this->lockKey($userId), 0) - now()->getTimestamp());
    }

    /**
     * @return bool verdadero si este error activó el bloqueo
     */
    public function hit(string $userId): bool
    {
        $this->cache->add($this->failsKey($userId), 0, self::LOCK_SECONDS);

        if ((int) $this->cache->increment($this->failsKey($userId)) >= self::MAX_FAILURES) {
            $this->cache->put($this->lockKey($userId), now()->getTimestamp() + self::LOCK_SECONDS, self::LOCK_SECONDS);
            $this->cache->forget($this->failsKey($userId));

            return true;
        }

        return false;
    }

    public function clear(string $userId): void
    {
        $this->cache->forget($this->failsKey($userId));
        $this->cache->forget($this->lockKey($userId));
    }

    private function failsKey(string $userId): string
    {
        return "pin:fails:{$userId}";
    }

    private function lockKey(string $userId): string
    {
        return "pin:lock:{$userId}";
    }
}
