<?php

namespace App\Services\Ai\Questions;

use Illuminate\Support\Facades\Cache;

/**
 * Tracks the one question-writing job a quiz may have at a time, and its outcome until the teacher sees it.
 */
class GenerationStatus
{
    /**
     * After this long a job that never reported back no longer blocks a new request.
     */
    public const STALE_AFTER_SECONDS = 300;

    /**
     * Claims the quiz for a new job.
     *
     * @return bool false while another job for the quiz is still running
     */
    public function start(int $quizId): bool
    {
        Cache::forget($this->outcomeKey($quizId));

        return Cache::add($this->runningKey($quizId), now()->timestamp, self::STALE_AFTER_SECONDS);
    }

    /**
     * @return int|null when the running job was started (Unix time), or null when none is running
     */
    public function runningSince(int $quizId): ?int
    {
        $since = Cache::get($this->runningKey($quizId));

        return $since === null ? null : (int) $since;
    }

    public function succeeded(int $quizId, int $added): void
    {
        $this->finish($quizId, ['added' => $added]);
    }

    public function failed(int $quizId, string $message): void
    {
        $this->finish($quizId, ['error' => $message]);
    }

    /**
     * The finished job's outcome, returned once.
     *
     * @return array{added?: int, error?: string}|null
     */
    public function pullOutcome(int $quizId): ?array
    {
        return Cache::pull($this->outcomeKey($quizId));
    }

    /**
     * @param  array{added?: int, error?: string}  $outcome
     */
    private function finish(int $quizId, array $outcome): void
    {
        Cache::put($this->outcomeKey($quizId), $outcome, now()->addDay());
        Cache::forget($this->runningKey($quizId));
    }

    private function runningKey(int $quizId): string
    {
        return "ai-generation.{$quizId}.running";
    }

    private function outcomeKey(int $quizId): string
    {
        return "ai-generation.{$quizId}.outcome";
    }
}
