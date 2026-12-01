<?php

namespace App\Services\Ai\Clients;

use App\Exceptions\Ai\GenerationFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends one prompt to Google Gemini and returns its text. Every failure becomes a GenerationFailed whose message
 * a teacher can read.
 *
 * Gemini models are often briefly overloaded and keys run out of quota, so one prompt may be tried with
 * several models and keys: another key when a key is out of quota or refused, the next model when a model
 * is busy, slow, missing or out of quota on every key. A mistake in the request itself is never retried.
 */
class GeminiClient implements AiClient
{
    /**
     * Tried in order when QUIZORA_AI_MODEL is empty. The lighter models at the end are rarely busy.
     */
    public const DEFAULT_MODELS = ['gemini-3.8-flash', 'gemini-3.7-flash', 'gemini-3.5-flash-lite', 'gemini-flash-lite-latest'];

    private const ATTEMPT_TIMEOUT_SECONDS = 60;

    private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    /**
     * @var list<string>
     */
    private readonly array $keys;

    /**
     * @var list<string>
     */
    private readonly array $models;

    /**
     * @param  string|list<?string>|null  $keys  One key, or several tried in order
     * @param  string|list<string>|null  $models  One model, a comma-separated list, or a list; empty means DEFAULT_MODELS
     * @param  int  $budgetSeconds  Time for all attempts together; with the backup's share it must stay inside the queued job's 240 seconds
     */
    public function __construct(string|array|null $keys, string|array|null $models = null, private readonly int $budgetSeconds = 200)
    {
        $this->keys = self::clean($keys);
        $models = self::clean(is_string($models) ? explode(',', $models) : $models);
        $this->models = $models === [] ? self::DEFAULT_MODELS : $models;
    }

    /**
     * @param  array<string, mixed>|null  $schema  When given, Gemini must answer with JSON that matches it
     *
     * @throws GenerationFailed
     */
    public function generate(string $system, string $prompt, ?array $schema = null, float $temperature = 0.7): string
    {
        if ($this->keys === []) {
            throw new GenerationFailed('The AI service is not set up yet (no key). Ask the site admin to add it.');
        }

        $config = ['temperature' => $temperature];
        if ($schema !== null) {
            $config += ['responseMimeType' => 'application/json', 'responseSchema' => $schema];
        }
        $body = [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
            'generationConfig' => $config,
        ];

        $startedAt = microtime(true);
        $message = 'Could not reach the AI service. Please try again in a minute.';
        foreach ($this->models as $model) {
            foreach ($this->keys as $i => $key) {
                $left = $this->budgetSeconds - (microtime(true) - $startedAt);
                if ($left < 10) {
                    throw new GenerationFailed($message);
                }

                try {
                    $response = Http::timeout((int) min(self::ATTEMPT_TIMEOUT_SECONDS, $left))->connectTimeout(15)
                        ->withHeaders(['x-goog-api-key' => $key])
                        ->post(sprintf(self::ENDPOINT, rawurlencode($model)), $body);
                } catch (ConnectionException) {
                    Log::warning('Gemini request failed', ['model' => $model, 'key' => $i + 1, 'status' => 'no answer']);
                    $message = 'The AI service is not answering right now. Please try again in a few minutes.';

                    continue 2;
                }

                if ($response->successful()) {
                    return $this->text($response);
                }
                $message = $this->explain($response, $model, $i + 1);
                if ($this->keyProblem($response)) {
                    continue;
                }
                if ($this->modelProblem($response)) {
                    continue 2;
                }

                throw new GenerationFailed($message);
            }
        }

        throw new GenerationFailed($message);
    }

    /**
     * @param  string|array<int, ?string>|null  $values
     * @return list<string>
     */
    private static function clean(string|array|null $values): array
    {
        return array_values(array_unique(array_filter(array_map(fn (?string $v): string => trim((string) $v), (array) $values))));
    }

    /**
     * Another key might succeed: this one is out of quota or was not accepted.
     */
    private function keyProblem(Response $response): bool
    {
        return in_array($response->status(), [401, 403, 429], true)
            || ($response->status() === 400 && str_contains((string) $response->json('error.message'), 'API key'));
    }

    /**
     * Another model might succeed: this one is busy, failing or no longer offered.
     */
    private function modelProblem(Response $response): bool
    {
        return $response->status() === 404 || $response->serverError();
    }

    private function explain(Response $response, string $model, int $keyNumber): string
    {
        Log::warning('Gemini request failed', ['model' => $model, 'key' => $keyNumber, 'status' => $response->status(), 'error' => $response->json('error.message')]);

        return match (true) {
            $response->status() === 429 => 'The AI service has reached its usage limit for now. Please try again later.',
            in_array($response->status(), [401, 403], true),
            $response->status() === 400 && str_contains((string) $response->json('error.message'), 'API key') => 'The AI service did not accept its key. Ask the site admin to check it.',
            $response->status() === 404 => 'The AI model set for this site was not found. Ask the site admin to check QUIZORA_AI_MODEL.',
            $response->serverError() => 'The AI service is having trouble right now. Please try again in a few minutes.',
            default => 'The AI service could not handle this request. Try asking for less at a time.',
        };
    }

    private function text(Response $response): string
    {
        if ($response->json('promptFeedback.blockReason') !== null) {
            throw new GenerationFailed('The AI service refused this request. Try different wording.');
        }
        if ($response->json('candidates.0.finishReason') === 'MAX_TOKENS') {
            throw new GenerationFailed('The AI answer was cut off. Ask for less at a time.');
        }

        $text = collect($response->json('candidates.0.content.parts', []))
            ->map(fn (mixed $part): string => is_array($part) && empty($part['thought']) ? (string) ($part['text'] ?? '') : '')
            ->implode('');

        if (trim($text) === '') {
            throw new GenerationFailed('The AI service gave an empty answer. Please try again.');
        }

        return $text;
    }
}
