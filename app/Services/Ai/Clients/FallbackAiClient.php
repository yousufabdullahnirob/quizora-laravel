<?php

namespace App\Services\Ai\Clients;

use App\Exceptions\Ai\GenerationFailed;

/**
 * Asks each AI service in turn until one answers: Gemini first, then the backup.
 * When all fail, the teacher sees the first service's reason, which is usually the more useful one.
 */
class FallbackAiClient implements AiClient
{
    /**
     * @param  non-empty-list<AiClient>  $clients
     */
    public function __construct(private readonly array $clients) {}

    public function generate(string $system, string $prompt, ?array $schema = null, float $temperature = 0.7): string
    {
        $first = null;
        foreach ($this->clients as $client) {
            try {
                return $client->generate($system, $prompt, $schema, $temperature);
            } catch (GenerationFailed $e) {
                $first ??= $e;
            }
        }

        throw $first;
    }
}
