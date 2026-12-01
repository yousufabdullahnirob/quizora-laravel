<?php

namespace App\Services\Ai\Results;

use Illuminate\Support\Facades\Cache;

/**
 * The teacher's recent questions about one quiz's results and their answers. One question is answered at a time.
 */
class ResultsConversation
{
    public const KEEP = 10;

    private const STALE_AFTER_SECONDS = 300;

    /**
     * Adds a question waiting for its answer.
     *
     * @return bool false while an earlier question is still being answered
     */
    public function ask(int $quizId, string $question): bool
    {
        if (! Cache::add($this->runningKey($quizId), now()->timestamp, self::STALE_AFTER_SECONDS)) {
            return false;
        }
        $entries = collect($this->entries($quizId))->reject(fn (array $e): bool => $e['answer'] === null && $e['error'] === null);
        $entries->push(['question' => $question, 'answer' => null, 'error' => null, 'asked_at' => now()->timestamp]);
        $this->save($quizId, $entries->take(-self::KEEP)->values()->all());

        return true;
    }

    /**
     * @return list<array{question: string, answer: ?string, error: ?string, asked_at: int}>
     */
    public function entries(int $quizId): array
    {
        return Cache::get($this->entriesKey($quizId), []);
    }

    /**
     * Answered questions before the waiting one, for context.
     *
     * @return list<array{question: string, answer: string}>
     */
    public function history(int $quizId): array
    {
        return collect($this->entries($quizId))->filter(fn (array $e): bool => $e['answer'] !== null)
            ->map(fn (array $e): array => ['question' => $e['question'], 'answer' => $e['answer']])->values()->all();
    }

    /**
     * The question waiting for an answer, if any.
     */
    public function pending(int $quizId): ?string
    {
        $last = collect($this->entries($quizId))->last();

        return $last !== null && $last['answer'] === null && $last['error'] === null ? $last['question'] : null;
    }

    public function runningSince(int $quizId): ?int
    {
        $since = Cache::get($this->runningKey($quizId));

        return $since === null ? null : (int) $since;
    }

    public function answered(int $quizId, string $answer): void
    {
        $this->finish($quizId, ['answer' => $answer]);
    }

    public function failed(int $quizId, string $message): void
    {
        $this->finish($quizId, ['error' => $message]);
    }

    public function clear(int $quizId): void
    {
        Cache::forget($this->entriesKey($quizId));
    }

    /**
     * @param  array{answer?: string, error?: string}  $outcome
     */
    private function finish(int $quizId, array $outcome): void
    {
        $entries = $this->entries($quizId);
        $last = array_key_last($entries);
        if ($last !== null && $entries[$last]['answer'] === null && $entries[$last]['error'] === null) {
            $entries[$last] = [...$entries[$last], ...$outcome];
            $this->save($quizId, $entries);
        }
        Cache::forget($this->runningKey($quizId));
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     */
    private function save(int $quizId, array $entries): void
    {
        Cache::put($this->entriesKey($quizId), $entries, now()->addWeek());
    }

    private function entriesKey(int $quizId): string
    {
        return "results-chat.{$quizId}.entries";
    }

    private function runningKey(int $quizId): string
    {
        return "results-chat.{$quizId}.running";
    }
}
