<?php

namespace App\Services;

use App\Models\Answer;
use App\Models\Attempt;
use App\Models\Question;
use App\Models\Quiz;
use Illuminate\Support\Collection;

/**
 * Class results for one quiz: summary numbers, per-student rows and per-question analysis.
 */
class QuizReport
{
    /**
     * @return array{submitted: Collection<int, array<string, mixed>>, not_submitted: Collection<int, array<string, mixed>>, late: Collection<int, array<string, mixed>>, summary: array<string, int>, buckets: list<int>}
     */
    public function results(Quiz $quiz): array
    {
        $members = $quiz->schoolClass->students()->orderBy('name')->get();
        $byStudent = $quiz->attempts()->with('student')->orderByDesc('submitted_at')->orderByDesc('started_at')->get()->groupBy('student_id');

        $rows = $byStudent->map(function (Collection $attempts): array {
            $done = $attempts->where('status', 'submitted')->values();

            return [
                'user' => $attempts->first()->student,
                'submitted_count' => $done->count(),
                'in_progress' => $attempts->contains('status', 'in_progress'),
                'cancelled' => $attempts->firstWhere('status', 'cancelled'),
                'best' => $done->where('needs_grading', false)->sortByDesc(fn (Attempt $a): int => $a->percent())->first(),
                'latest' => $done->first(),
                'first_attempt' => $attempts->first(),
                'late' => $done->contains('is_late', true),
                'needs_grading' => $done->contains('needs_grading', true),
            ];
        });

        $submitted = $rows->where('submitted_count', '>', 0)->sortByDesc(fn (array $r): int => $r['best']?->percent() ?? -1)->values();
        $submittedIds = $submitted->map(fn (array $r): int => $r['user']->id)->all();
        $notSubmitted = $members->reject(fn ($m): bool => in_array($m->id, $submittedIds, true))->map(fn ($m): array => [
            'user' => $m,
            'in_progress' => $rows->get($m->id)['in_progress'] ?? false,
            'cancelled' => $rows->get($m->id)['cancelled'] ?? null,
        ])->values();

        $scores = $submitted->pluck('best')->filter()->map(fn (Attempt $a): int => $a->percent())->values();
        $buckets = [0, 0, 0, 0, 0];
        foreach ($scores as $score) {
            $buckets[min(4, intdiv(max(0, $score), 20))]++;
        }

        return [
            'submitted' => $submitted,
            'not_submitted' => $notSubmitted,
            'late' => $submitted->where('late', true)->values(),
            'summary' => [
                'members' => $members->count(),
                'submitted' => $submitted->count(),
                'avg' => (int) round($scores->avg() ?? 0),
                'high' => (int) ($scores->max() ?? 0),
                'low' => (int) ($scores->min() ?? 0),
                'pass_rate' => $scores->isEmpty() ? 0 : (int) round($scores->filter(fn (int $s): bool => $s >= $quiz->pass_percent)->count() / $scores->count() * 100),
                'pending' => $submitted->where('needs_grading', true)->count(),
            ],
            'buckets' => $buckets,
        ];
    }

    /**
     * How many submitted attempts got each question right, and how often each option was picked.
     *
     * @return Collection<int, array{question: Question, answered: int, correct_pct: ?int, picks: array<int, int>}>
     */
    public function questionAnalysis(Quiz $quiz): Collection
    {
        $answers = Answer::query()
            ->whereIn('attempt_id', $quiz->attempts()->where('status', 'submitted')->select('id'))
            ->get()->groupBy('question_id');

        return $quiz->questions()->with('options')->get()->map(function ($question) use ($answers): array {
            $mine = $answers->get($question->id, collect());
            $picks = [];
            foreach ($mine as $answer) {
                foreach ($answer->selectedIds() as $id) {
                    $picks[$id] = ($picks[$id] ?? 0) + 1;
                }
            }

            return [
                'question' => $question,
                'answered' => $mine->count(),
                'correct_pct' => $mine->isEmpty() ? null : (int) round($mine->filter(fn (Answer $a): bool => $a->is_correct === true)->count() / $mine->count() * 100),
                'picks' => $picks,
            ];
        });
    }
}
