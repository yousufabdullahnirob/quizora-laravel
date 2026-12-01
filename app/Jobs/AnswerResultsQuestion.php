<?php

namespace App\Jobs;

use App\Exceptions\Ai\GenerationFailed;
use App\Models\Quiz;
use App\Services\Ai\Results\ResultsAnalyst;
use App\Services\Ai\Results\ResultsBrief;
use App\Services\Ai\Results\ResultsConversation;
use App\Services\QuizReport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Answers a teacher's question about results away from the web request, so a slow AI service never holds up
 * students who are taking an exam on the same server.
 */
class AnswerResultsQuestion implements ShouldQueue
{
    use Queueable;

    /**
     * Each attempt may cost money at the AI service, so a failure is reported instead of retried.
     */
    public int $tries = 1;

    public int $timeout = 240;

    public function __construct(public int $quizId, public string $question) {}

    public function handle(ResultsAnalyst $analyst, ResultsConversation $conversation, QuizReport $report): void
    {
        $quiz = Quiz::query()->find($this->quizId);
        if ($quiz === null) {
            $conversation->failed($this->quizId, 'This quiz no longer exists.');

            return;
        }

        // Built now, not when the question was asked, so the answer uses the latest submissions.
        $brief = ResultsBrief::for($quiz, $report);
        $history = $conversation->history($quiz->id);

        try {
            $conversation->answered($quiz->id, $analyst->answer($this->question, $brief, $history));
        } catch (GenerationFailed $e) {
            $conversation->failed($quiz->id, $e->getMessage());
        }
    }

    public function failed(?Throwable $exception): void
    {
        app(ResultsConversation::class)->failed($this->quizId, 'Something went wrong while answering. Please try again.');
    }
}
