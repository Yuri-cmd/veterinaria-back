<?php

namespace App\Core\Ai;

use App\Core\Ai\Contracts\AiProvider;
use App\Core\Ai\Exceptions\AiProviderException;
use App\Core\Ai\Providers\GeminiProvider;
use App\Core\Ai\Providers\OpenAiProvider;

/**
 * Elige el proveedor de IA según la configuración. Agregar uno nuevo
 * es una implementación de AiProvider más una entrada en este match.
 */
final class AiManager
{
    public function driver(?string $name = null): AiProvider
    {
        $name ??= (string) config('ai.default');

        /** @var array{api_key: ?string, model: string, base_url: string}|null $config */
        $config = config("ai.drivers.{$name}");

        if ($config === null) {
            throw AiProviderException::unknownDriver($name);
        }

        $timeout = (int) config('ai.timeout', 30);

        return match ($name) {
            'gemini' => new GeminiProvider($config['api_key'], $config['model'], $config['base_url'], $timeout),
            'openai' => new OpenAiProvider($config['api_key'], $config['model'], $config['base_url'], $timeout),
            default => throw AiProviderException::unknownDriver($name),
        };
    }
}
