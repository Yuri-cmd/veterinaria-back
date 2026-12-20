<?php

namespace App\Core\Ai;

/**
 * Petición neutral al proveedor: ningún detalle propio de Gemini u OpenAI.
 */
final readonly class AiRequest
{
    public function __construct(
        public string $prompt,
        public ?string $system = null,
        public float $temperature = 0.2,
        public ?int $maxTokens = null,
        public ?string $model = null,
    ) {}
}
