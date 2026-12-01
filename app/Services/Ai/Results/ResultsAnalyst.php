<?php

namespace App\Services\Ai\Results;

use App\Exceptions\Ai\GenerationFailed;

/**
 * Answers a teacher's question about one quiz's results. Each AI service Quizora can use is one implementation.
 */
interface ResultsAnalyst
{
    /**
     * @param  list<array{question: string, answer: string}>  $history  Earlier questions and answers, oldest first
     * @return string Plain text for the teacher
     *
     * @throws GenerationFailed with a message that can be shown to the teacher
     */
    public function answer(string $question, ResultsBrief $brief, array $history = []): string;

    /**
     * True when the answer is a fixed summary and not written by an AI.
     */
    public function isSample(): bool;
}
