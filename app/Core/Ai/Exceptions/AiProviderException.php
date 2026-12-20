<?php

namespace App\Core\Ai\Exceptions;

use RuntimeException;

final class AiProviderException extends RuntimeException
{
    public static function notConfigured(string $provider): self
    {
        return new self("El proveedor de IA '{$provider}' no tiene clave configurada.");
    }

    public static function unknownDriver(string $driver): self
    {
        return new self("Proveedor de IA desconocido: '{$driver}'.");
    }

    public static function requestFailed(string $provider, int $status): self
    {
        return new self("El proveedor de IA '{$provider}' respondió con error {$status}.");
    }

    public static function unavailable(string $provider): self
    {
        return new self("El proveedor de IA '{$provider}' no está disponible (sin respuesta a tiempo).");
    }

    public static function emptyResponse(string $provider): self
    {
        return new self("El proveedor de IA '{$provider}' devolvió una respuesta vacía.");
    }
}
