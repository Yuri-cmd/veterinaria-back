<?php

namespace App\Core\Ai\Providers;

use App\Core\Ai\AiRequest;
use App\Core\Ai\AiResponse;
use App\Core\Ai\Contracts\AiProvider;
use App\Core\Ai\Exceptions\AiProviderException;
use App\Core\Ai\Providers\Concerns\SendsWithRetry;
use Illuminate\Support\Facades\Http;

final class OpenAiProvider implements AiProvider
{
    use SendsWithRetry;

    public function __construct(
        private readonly ?string $apiKey,
        private readonly string $model,
        private readonly string $baseUrl,
        private readonly int $timeout = 30,
    ) {}

    public function name(): string
    {
        return 'openai';
    }

    public function generate(AiRequest $request): AiResponse
    {
        if ($this->apiKey === null || $this->apiKey === '') {
            throw AiProviderException::notConfigured($this->name());
        }

        $model = $request->model ?? $this->model;

        $messages = [];
        if ($request->system !== null) {
            $messages[] = ['role' => 'system', 'content' => $request->system];
        }
        $messages[] = ['role' => 'user', 'content' => $request->prompt];

        $payload = array_filter([
            'model' => $model,
            'messages' => $messages,
            'temperature' => $request->temperature,
            'max_completion_tokens' => $request->maxTokens,
        ], fn (mixed $value): bool => $value !== null);

        $response = $this->postWithRetry(
            Http::baseUrl($this->baseUrl)
                ->withToken($this->apiKey)
                ->timeout($this->timeout)
                ->acceptJson(),
            '/v1/chat/completions',
            $payload,
        );

        if ($response->failed()) {
            throw AiProviderException::requestFailed($this->name(), $response->status());
        }

        $text = trim((string) $response->json('choices.0.message.content', ''));

        if ($text === '') {
            throw AiProviderException::emptyResponse($this->name());
        }

        return new AiResponse(
            text: $text,
            provider: $this->name(),
            model: $model,
            inputTokens: $response->json('usage.prompt_tokens'),
            outputTokens: $response->json('usage.completion_tokens'),
        );
    }
}
