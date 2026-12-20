<?php

namespace App\Core\Ai;

final readonly class AiResponse
{
    public function __construct(
        public string $text,
        public string $provider,
        public string $model,
        public ?int $inputTokens = null,
        public ?int $outputTokens = null,
    ) {}
}
