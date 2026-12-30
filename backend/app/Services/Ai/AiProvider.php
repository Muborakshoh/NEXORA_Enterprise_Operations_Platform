<?php

namespace App\Services\Ai;

use App\Models\AIAssistant;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Talks to the AI providers. There is always either a real answer or an error:
 * 503 when nothing is configured, 502 when the provider did not answer.
 */
class AiProvider
{
    public const PROVIDERS = ['groq', 'gemini'];

    private const GROQ = 'https://api.groq.com/openai/v1';
    private const GEMINI = 'https://generativelanguage.googleapis.com/v1beta';

    /** Below the 30 seconds that the browser waits. */
    private const TIMEOUT = 25;

    /**
     * @param  list<array{role: string, content: string}>  $messages  roles: user, assistant
     */
    public function complete(AIAssistant $assistant, array $messages, ?string $system = null, bool $json = false): string
    {
        $this->assertConfigured($assistant);

        $temperature = (float) ($assistant->config['temperature'] ?? 0.7);
        $maxTokens = (int) ($assistant->config['max_tokens'] ?? 2048);

        $answer = $assistant->provider === 'groq'
            ? $this->groq($assistant, $messages, $system, $json, $temperature, $maxTokens)
            : $this->gemini($assistant, $messages, $system, $json, $temperature, $maxTokens);

        if (! is_string($answer) || trim($answer) === '') {
            $this->fail('The AI provider returned an empty answer. Please try again.');
        }

        return $answer;
    }

    /**
     * The models that a key gives access to, which also proves that the key works.
     *
     * @return list<array{id: string, name: string, context_window: ?int}>
     */
    public function models(string $provider, string $key): array
    {
        $models = $provider === 'groq'
            ? collect($this->read(fn () => $this->http(['Authorization' => 'Bearer '.$key])->get(self::GROQ.'/models'))['data'] ?? [])
                ->filter(fn ($m) => ($m['active'] ?? true) !== false)
                ->map(fn ($m) => ['id' => $m['id'], 'name' => $m['id'], 'context_window' => $m['context_window'] ?? null])
            : collect($this->read(fn () => $this->http(['x-goog-api-key' => $key])->get(self::GEMINI.'/models', ['pageSize' => 200]))['models'] ?? [])
                ->filter(fn ($m) => in_array('generateContent', $m['supportedGenerationMethods'] ?? [], true))
                ->map(fn ($m) => [
                    'id' => preg_replace('~^models/~', '', $m['name']),
                    'name' => $m['displayName'] ?? $m['name'],
                    'context_window' => $m['inputTokenLimit'] ?? null,
                ]);

        return $models->sortBy('name')->values()->all();
    }

    public function isConfigured(AIAssistant $assistant): bool
    {
        return in_array($assistant->provider, self::PROVIDERS, true) && ! empty($assistant->api_key);
    }

    private function assertConfigured(AIAssistant $assistant): void
    {
        abort_unless($assistant->is_active, 409, 'This assistant is switched off.');
        abort_unless(
            $this->isConfigured($assistant),
            503,
            'This assistant is not connected to an AI provider. An administrator can add a provider and an API key.',
        );
    }

    private function groq(AIAssistant $assistant, array $messages, ?string $system, bool $json, float $temperature, int $maxTokens): mixed
    {
        $data = $this->read(fn () => $this->http(['Authorization' => 'Bearer '.$assistant->api_key])->post(self::GROQ.'/chat/completions', [
            'model' => $assistant->model,
            'messages' => [...($system ? [['role' => 'system', 'content' => $system]] : []), ...$messages],
            'temperature' => $temperature,
            'max_tokens' => $maxTokens,
        ] + ($json ? ['response_format' => ['type' => 'json_object']] : [])));

        return $data['choices'][0]['message']['content'] ?? null;
    }

    private function gemini(AIAssistant $assistant, array $messages, ?string $system, bool $json, float $temperature, int $maxTokens): mixed
    {
        // The key goes in a header: URLs end up in logs and error messages.
        $data = $this->read(fn () => $this->http(['x-goog-api-key' => $assistant->api_key])->post(
            self::GEMINI.'/models/'.rawurlencode($assistant->model).':generateContent',
            [
                'contents' => array_map(fn ($m) => [
                    'role' => $m['role'] === 'assistant' ? 'model' : 'user',
                    'parts' => [['text' => $m['content']]],
                ], $messages),
                'generationConfig' => ['temperature' => $temperature, 'maxOutputTokens' => $maxTokens]
                    + ($json ? ['responseMimeType' => 'application/json'] : []),
            ] + ($system ? ['systemInstruction' => ['parts' => [['text' => $system]]]] : []),
        ));

        return collect($data['candidates'][0]['content']['parts'] ?? [])->pluck('text')->implode('');
    }

    private function http(array $headers)
    {
        return Http::withHeaders($headers)->timeout(self::TIMEOUT)->acceptJson();
    }

    /** @param callable(): Response $request */
    private function read(callable $request): array
    {
        try {
            $response = $request();
        } catch (ConnectionException) {
            Log::warning('The AI provider could not be reached.');
            $this->fail('The AI provider could not be reached. Please try again later.');
        }

        if ($response->successful()) {
            return $response->json() ?? [];
        }

        // Without the body: providers quote the rejected key in it.
        Log::warning('The AI provider answered with an error.', ['status' => $response->status()]);
        $this->fail(match (true) {
            // Gemini answers 400 to an invalid key.
            in_array($response->status(), [400, 401, 403], true) => 'The AI provider rejected the request. Check the API key and the model.',
            $response->status() === 404 => 'The AI provider does not know this model.',
            $response->status() === 429 => 'The limit of the AI provider is reached. Please try again later.',
            default => 'The AI provider did not return an answer. Please try again later.',
        });
    }

    private function fail(string $message): never
    {
        throw new HttpException(502, $message);
    }
}
