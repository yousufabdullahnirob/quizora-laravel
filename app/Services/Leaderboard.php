<?php

namespace App\Services;

use App\Models\Attempt;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Class rankings for the student leaderboard page.
 */
class Leaderboard
{
    /**
     * Class members ranked by the average of their best released attempt on each quiz.
     * Equal results share a rank; students with no result have a null rank.
     *
     * @return Collection<int, array{user: User, quizzes: int, avg: int, points: float, rank: ?int}>
     */
    public function forClass(SchoolClass $class): Collection
    {
        $attempts = Attempt::query()->where('status', 'submitted')->where('needs_grading', false)
            ->whereRelation('quiz', 'class_id', $class->id)->with('quiz')->get()
            ->filter(fn (Attempt $a): bool => $a->quiz->resultsVisible())
            ->groupBy('student_id');

        $rows = $class->students()->get()->map(function (User $user) use ($attempts): array {
            $best = $attempts->get($user->id, collect())->groupBy('quiz_id')
                ->map(fn (Collection $g): Attempt => $g->sortByDesc(fn (Attempt $a): int => $a->percent())->first());

            return [
                'user' => $user,
                'quizzes' => $best->count(),
                'avg' => $best->isEmpty() ? 0 : (int) round($best->avg(fn (Attempt $a): int => $a->percent())),
                'points' => (float) $best->sum('score'),
                'rank' => null,
            ];
        })->sort(fn (array $a, array $b): int => [$b['avg'], $b['quizzes'], $b['points'], $a['user']->name]
            <=> [$a['avg'], $a['quizzes'], $a['points'], $b['user']->name])->values();

        $rank = 0;
        $previous = null;

        return $rows->map(function (array $row, int $i) use (&$rank, &$previous): array {
            $signature = "{$row['avg']}|{$row['quizzes']}|{$row['points']}";
            if ($signature !== $previous) {
                $rank = $i + 1;
            }
            $previous = $signature;
            $row['rank'] = $row['quizzes'] ? $rank : null;

            return $row;
        });
    }
}
