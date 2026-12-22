<?php

namespace App\Modules\Auth\Application\Sessions;

/**
 * Descripción corta y legible de un dispositivo a partir del User-Agent ("Chrome en Windows").
 * Es solo una ayuda para reconocer la sesión; no se usa para decidir nada.
 */
final class DeviceLabel
{
    public static function from(?string $userAgent): string
    {
        if ($userAgent === null || $userAgent === '') {
            return 'Dispositivo desconocido';
        }

        return self::browser($userAgent).' en '.self::system($userAgent);
    }

    private static function browser(string $ua): string
    {
        return match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') || str_contains($ua, 'CriOS/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => 'Navegador',
        };
    }

    private static function system(string $ua): string
    {
        return match (true) {
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') || str_contains($ua, 'iPod') => 'iOS',
            str_contains($ua, 'Macintosh') || str_contains($ua, 'Mac OS X') => 'macOS',
            str_contains($ua, 'CrOS') => 'ChromeOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'un sistema desconocido',
        };
    }
}
