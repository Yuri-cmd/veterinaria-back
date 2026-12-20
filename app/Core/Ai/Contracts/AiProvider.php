<?php

namespace App\Core\Ai\Contracts;

use App\Core\Ai\AiRequest;
use App\Core\Ai\AiResponse;
use App\Core\Ai\Exceptions\AiProviderException;

interface AiProvider
{
    /**
     * Nombre del proveedor (gemini, openai...).
     */
    public function name(): string;

    /**
     * @throws AiProviderException
     */
    public function generate(AiRequest $request): AiResponse;
}
