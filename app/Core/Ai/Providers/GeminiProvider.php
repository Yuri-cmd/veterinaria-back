<?php

namespace App\Core\Ai\Providers;

use App\Core\Ai\AiRequest;
use App\Core\Ai\AiResponse;
use App\Core\Ai\Contracts\AiProvider;
use App\Core\Ai\Exceptions\AiProviderException;
use App\Core\Ai\Providers\Concerns\SendsWithRetry;
use Illuminate\Support\Facades\Http;

final class GeminiProvider implements AiProvider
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
        return 'gemini';
    }

    public function generate(AiRequest $request): AiResponse
    {
        if ($this->apiKey === null || $this->apiKey === '') {
            throw AiProviderException::notConfigured($this->name());
        }

        $model = $request->model ?? $this->model;

        $payload = [
            'contents' => [['role' => 'user', 'parts' => [['text' => $request->prompt]]]],
            'generationConfig' => array_filter([
                'temperature' => $request->temperature,
                'maxOutputTokens' => $request->maxTokens,
            ], fn (mixed $value): bool => $value !== null),
        ];

        if ($request->system !== null) {
            $payload['systemInstruction'] = ['parts' => [['text' => $request->system]]];
        }

        $response = $this->postWithRetry(
            Http::baseUrl($this->baseUrl)
                ->withHeaders(['x-goog-api-key' => $this->apiKey])
                ->timeout($this->timeout)
                ->acceptJson(),
            "/v1beta/models/{$model}:generateContent",
            $payload,
        );

        if ($response->failed()) {
            throw AiProviderException::requestFailed($this->name(), $response->status());
        }

        /** @var list<array{text?: string, thought?: bool}> $parts */
        $parts = $response->json('candidates.0.content.parts', []);
        $answerParts = array_filter($parts, fn (array $part): bool => ($part['thought'] ?? false) !== true);
        $text = trim(implode('', array_map(fn (array $part): string => $part['text'] ?? '', $answerParts)));

        if ($text === '') {
            throw AiProviderException::emptyResponse($this->name());
        }

        return new AiResponse(
            text: $text,
            provider: $this->name(),
            model: $model,
            inputTokens: $response->json('usageMetadata.promptTokenCount'),
            outputTokens: $response->json('usageMetadata.candidatesTokenCount'),
        );
    }
}
