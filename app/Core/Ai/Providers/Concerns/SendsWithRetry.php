<?php

namespace App\Core\Ai\Providers\Concerns;

use App\Core\Ai\Exceptions\AiProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Throwable;

trait SendsWithRetry
{
    /**
     * Envía el POST reintentando ante fallos transitorios (timeout, 429 y 5xx).
     * Un fallo definitivo sale siempre como AiProviderException, nunca como excepción de red.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws AiProviderException
     */
    private function postWithRetry(PendingRequest $http, string $path, array $payload): Response
    {
        try {
            return $http
                ->retry(2, 700, fn (Throwable $exception): bool => $this->isTransient($exception), throw: false)
                ->post($path, $payload);
        } catch (ConnectionException) {
            throw AiProviderException::unavailable($this->name());
        }
    }

    private function isTransient(Throwable $exception): bool
    {
        if ($exception instanceof ConnectionException) {
            return true;
        }

        return $exception instanceof RequestException
            && in_array($exception->response->status(), [429, 500, 502, 503, 504], true);
    }
}
