<?php

namespace App\Services\Ai\Clients;

use App\Exceptions\Ai\GenerationFailed;

/**
 * Sends one prompt to an AI service and returns its text.
 */
interface AiClient
{
    /**
     * @param  array<string, mixed>|null  $schema  When given, the answer must be JSON matching it (Gemini's schema style:
     *                                             upper-case types such as OBJECT, ARRAY, STRING)
     *
     * @throws GenerationFailed with a message that can be shown to the teacher
     */
    public function generate(string $system, string $prompt, ?array $schema = null, float $temperature = 0.7): string;
}
