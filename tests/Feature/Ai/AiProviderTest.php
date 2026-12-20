<?php

use App\Core\Ai\AiManager;
use App\Core\Ai\AiRequest;
use App\Core\Ai\Contracts\AiProvider;
use App\Core\Ai\Exceptions\AiProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    config([
        'ai.default' => 'gemini',
        'ai.drivers.gemini.api_key' => 'clave-gemini-falsa',
        'ai.drivers.openai.api_key' => 'clave-openai-falsa',
    ]);
});

it('usa Gemini por defecto y mapea la respuesta al formato neutral', function (): void {
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => 'Hola desde Gemini']]]]],
            'usageMetadata' => ['promptTokenCount' => 7, 'candidatesTokenCount' => 3],
        ]),
    ]);

    $response = app(AiProvider::class)->generate(new AiRequest(prompt: 'Saluda', system: 'Eres breve'));

    expect($response->text)->toBe('Hola desde Gemini')
        ->and($response->provider)->toBe('gemini')
        ->and($response->inputTokens)->toBe(7)
        ->and($response->outputTokens)->toBe(3);

    Http::assertSent(fn ($request) => $request->hasHeader('x-goog-api-key', 'clave-gemini-falsa')
        && $request['systemInstruction']['parts'][0]['text'] === 'Eres breve');
});

it('ignora las partes de razonamiento de Gemini y devuelve solo la respuesta', function (): void {
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [
                ['text' => 'pensando en voz alta', 'thought' => true],
                ['text' => 'ok'],
            ]]]],
        ]),
    ]);

    $response = app(AiProvider::class)->generate(new AiRequest(prompt: 'Responde solo: ok'));

    expect($response->text)->toBe('ok');
});

it('cambia a OpenAI solo con la configuración, sin tocar el código que lo usa', function (): void {
    config(['ai.default' => 'openai']);
    Http::fake([
        'api.openai.com/*' => Http::response([
            'choices' => [['message' => ['content' => 'Hola desde OpenAI']]],
            'usage' => ['prompt_tokens' => 5, 'completion_tokens' => 4],
        ]),
    ]);

    $response = app(AiProvider::class)->generate(new AiRequest(prompt: 'Saluda'));

    expect($response->text)->toBe('Hola desde OpenAI')
        ->and($response->provider)->toBe('openai')
        ->and($response->outputTokens)->toBe(4);

    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer clave-openai-falsa'));
});

it('falla con un error claro si falta la clave y no llama a la red', function (): void {
    config(['ai.drivers.gemini.api_key' => null]);
    Http::fake();

    app(AiProvider::class)->generate(new AiRequest(prompt: 'Hola'));
})->throws(AiProviderException::class, 'no tiene clave configurada');

it('convierte un error HTTP del proveedor en una excepción propia sin exponer la respuesta', function (): void {
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => 'detalle interno'], 500)]);

    app(AiProvider::class)->generate(new AiRequest(prompt: 'Hola'));
})->throws(AiProviderException::class, 'error 500');

it('reintenta ante un error transitorio del proveedor y termina respondiendo', function (): void {
    Sleep::fake();
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::sequence()
            ->push(['error' => 'sobrecargado'], 503)
            ->push(['candidates' => [['content' => ['parts' => [['text' => 'ok']]]]]]),
    ]);

    $response = app(AiProvider::class)->generate(new AiRequest(prompt: 'Hola'));

    expect($response->text)->toBe('ok');
    Http::assertSentCount(2);
});

it('no reintenta un error definitivo como una clave inválida', function (): void {
    Sleep::fake();
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => 'clave inválida'], 403)]);

    expect(fn () => app(AiProvider::class)->generate(new AiRequest(prompt: 'Hola')))
        ->toThrow(AiProviderException::class, 'error 403');
    Http::assertSentCount(1);
});

it('convierte un timeout en una excepción propia tras agotar los reintentos', function (): void {
    Sleep::fake();
    Http::fake(fn () => throw new ConnectionException('cURL error 28: timeout'));

    app(AiProvider::class)->generate(new AiRequest(prompt: 'Hola'));
})->throws(AiProviderException::class, 'no está disponible');

it('rechaza un proveedor desconocido', function (): void {
    app(AiManager::class)->driver('inexistente');
})->throws(AiProviderException::class, 'desconocido');
