<?php

namespace App\Modules\Health\Http\Controllers;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Estado de las dependencias del sistema. 200 si todo responde; 503 si algo falla.
 * No expone mensajes de error internos: esos quedan en el log.
 */
final class HealthController
{
    /**
     * Estado de las dependencias del sistema.
     *
     * @response array{status: 'ok'|'degraded', checks: array{database: array{status: 'ok'|'fail'}, cache: array{status: 'ok'|'fail'}, storage: array{status: 'ok'|'fail'}}}
     * @response 503 array{status: 'ok'|'degraded', checks: array{database: array{status: 'ok'|'fail'}, cache: array{status: 'ok'|'fail'}, storage: array{status: 'ok'|'fail'}}}
     */
    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => $this->runCheck('database', fn (): bool => DB::select('SELECT 1') !== []),
            'cache' => $this->runCheck('cache', function (): bool {
                Cache::put('health:probe', 'ok', 10);

                return Cache::get('health:probe') === 'ok';
            }),
            'storage' => $this->runCheck('storage', function (): bool {
                Storage::disk('local')->put('health/probe.txt', 'ok');

                return Storage::disk('local')->delete('health/probe.txt');
            }),
        ];

        $healthy = ! in_array('fail', array_column($checks, 'status'), true);

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'checks' => $checks,
        ], $healthy ? 200 : 503);
    }

    /**
     * @param  Closure(): bool  $probe
     * @return array{status: 'ok'|'fail'}
     */
    private function runCheck(string $name, Closure $probe): array
    {
        try {
            return ['status' => $probe() ? 'ok' : 'fail'];
        } catch (Throwable $exception) {
            Log::warning('Health check falló', ['check' => $name, 'error' => $exception->getMessage()]);

            return ['status' => 'fail'];
        }
    }
}
