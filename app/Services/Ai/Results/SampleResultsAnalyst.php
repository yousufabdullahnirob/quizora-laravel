<?php

namespace App\Services\Ai\Results;

/**
 * Stands in until an AI service is connected: it cannot read the question, so it always gives the main numbers.
 */
class SampleResultsAnalyst implements ResultsAnalyst
{
    public function answer(string $question, ResultsBrief $brief, array $history = []): string
    {
        return "No AI service is connected yet, so your question was not read. Here are the main numbers:\n\n".$brief->overview;
    }

    public function isSample(): bool
    {
        return true;
    }
}
