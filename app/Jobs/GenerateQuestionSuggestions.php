<?php

namespace App\Jobs;

use App\Exceptions\Ai\GenerationFailed;
use App\Models\Quiz;
use App\Services\Ai\Questions\GenerationRequest;
use App\Services\Ai\Questions\GenerationStatus;
use App\Services\Ai\Questions\QuestionDrafter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Writes question suggestions away from the web request, since an AI service can take a minute to answer.
 */
class GenerateQuestionSuggestions implements ShouldQueue
{
    use Queueable;

    /**
     * Each attempt may cost money at the AI service, so a failure is reported instead of retried.
     */
    public int $tries = 1;

    public int $timeout = 240;

    public function __construct(
        public int $quizId,
        public GenerationRequest $request,
        public float $points,
        public string $source,
    ) {}

    public function handle(QuestionDrafter $drafter, GenerationStatus $status): void
    {
        $quiz = Quiz::query()->find($this->quizId);
        if ($quiz === null) {
            return;
        }

        try {
            $status->succeeded($quiz->id, $drafter->draft($quiz, $this->request, $this->points, $this->source));
        } catch (GenerationFailed $e) {
            $status->failed($quiz->id, $e->getMessage());
        }
    }

    public function failed(?Throwable $exception): void
    {
        app(GenerationStatus::class)->failed($this->quizId, 'Something went wrong while writing the questions. Please try again.');
    }
}
