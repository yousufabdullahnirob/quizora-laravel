<?php

namespace App\Services\Ai\Clients;

use App\Exceptions\Ai\GenerationFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends one prompt to Groq (an OpenAI-style chat API) and returns its text. Used as the backup when Gemini
 * cannot answer. Like GeminiClient, it moves on to the next model when one is busy or no longer offered.
 */
class GroqClient implements AiClient
{
    /**
     * Tried in order when QUIZORA_GROQ_MODEL is empty.
     */
    public const DEFAULT_MODELS = ['openai/gpt-oss-120b', 'openai/gpt-oss-20b'];

    private const ENDPOINT = 'https://api.groq.com/openai/v1/chat/completions';

    private const ATTEMPT_TIMEOUT_SECONDS = 30;

    /**
     * @var list<string>
     */
    private readonly array $models;

    /**
     * @param  string|list<string>|null  $models  One model, a comma-separated list, or a list; empty means DEFAULT_MODELS
     * @param  int  $budgetSeconds  Time for all attempts together
     */
    public function __construct(
        private readonly ?string $key,
        string|array|null $models = null,
        private readonly int $budgetSeconds = 60,
    ) {
        $models = array_values(array_filter(array_map('trim', is_string($models) ? explode(',', $models) : (array) $models)));
        $this->models = $models === [] ? self::DEFAULT_MODELS : $models;
    }

    public function hasKey(): bool
    {
        return trim((string) $this->key) !== '';
    }

    public function generate(string $system, string $prompt, ?array $schema = null, float $temperature = 0.7): string
    {
        if (! $this->hasKey()) {
            throw new GenerationFailed('The AI service is not set up yet (no key). Ask the site admin to add it.');
        }

        if ($schema !== null) {
            $system .= "\n\nAnswer with one JSON object only, with no other text. It must match this JSON Schema:\n"
                .json_encode(self::jsonSchema($schema), JSON_UNESCAPED_SLASHES);
        }

        $startedAt = microtime(true);
        $message = 'The backup AI service is not answering right now. Please try again in a few minutes.';
        foreach ($this->models as $model) {
            $left = $this->budgetSeconds - (microtime(true) - $startedAt);
            if ($left < 5) {
                break;
            }

            $body = [
                'model' => $model,
                'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $prompt]],
                'temperature' => $temperature,
            ];
            if ($schema !== null) {
                $body['response_format'] = ['type' => 'json_object'];
            }

            try {
                $response = Http::timeout((int) min(self::ATTEMPT_TIMEOUT_SECONDS, $left))->connectTimeout(10)
                    ->withToken((string) $this->key)->post(self::ENDPOINT, $body);
            } catch (ConnectionException) {
                Log::warning('Groq request failed', ['model' => $model, 'status' => 'no answer']);

                continue;
            }

            if ($response->successful()) {
                return $this->text($response);
            }
            $message = $this->explain($response, $model);
            if (! $this->modelProblem($response)) {
                break;
            }
        }

        throw new GenerationFailed($message);
    }

    /**
     * Turns Gemini's schema style (upper-case types, propertyOrdering) into standard JSON Schema.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    public static function jsonSchema(array $schema): array
    {
        $out = [];
        foreach ($schema as $key => $value) {
            if ($key === 'propertyOrdering') {
                continue;
            }
            $out[$key] = match (true) {
                $key === 'type' && is_string($value) => strtolower($value),
                is_array($value) && $key !== 'required' && $key !== 'enum' => self::jsonSchema($value),
                default => $value,
            };
        }

        return $out;
    }

    /**
     * Another model might succeed: this one is busy, out of its own limit, failing or no longer offered.
     */
    private function modelProblem(Response $response): bool
    {
        $code = (string) $response->json('error.code');

        return in_array($response->status(), [404, 429], true) || $response->serverError()
            || in_array($code, ['model_not_found', 'model_decommissioned'], true);
    }

    private function explain(Response $response, string $model): string
    {
        Log::warning('Groq request failed', ['model' => $model, 'status' => $response->status(), 'error' => $response->json('error.message')]);

        return match (true) {
            $response->status() === 429 => 'The AI service has reached its usage limit for now. Please try again later.',
            in_array($response->status(), [401, 403], true) => 'The backup AI service did not accept its key. Ask the site admin to check QUIZORA_GROQ_KEY.',
            $response->status() === 404 || in_array((string) $response->json('error.code'), ['model_not_found', 'model_decommissioned'], true) => 'The backup AI model was not found. Ask the site admin to check QUIZORA_GROQ_MODEL.',
            $response->serverError() => 'The AI service is having trouble right now. Please try again in a few minutes.',
            default => 'The AI service could not handle this request. Try asking for less at a time.',
        };
    }

    private function text(Response $response): string
    {
        if ($response->json('choices.0.finish_reason') === 'length') {
            throw new GenerationFailed('The AI answer was cut off. Ask for less at a time.');
        }

        $text = (string) $response->json('choices.0.message.content');
        if (trim($text) === '') {
            throw new GenerationFailed('The AI service gave an empty answer. Please try again.');
        }

        return $text;
    }
}
