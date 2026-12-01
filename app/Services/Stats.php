<?php

namespace App\Services;

use App\Models\Attempt;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Numbers for dashboards, results and profile pages.
 */
class Stats
{
    /**
     * `attempts` are submitted attempts (newest first), each with a `visible` flag. Averages use the best
     * visible attempt per quiz.
     *
     * @return array<string, mixed>
     */
    public function student(User $student): array
    {
        $attempts = Attempt::query()->where('student_id', $student->id)->where('status', 'submitted')
            ->with('quiz.schoolClass')->orderBy('submitted_at')->orderBy('id')->get()
            ->each(function (Attempt $a): void {
                $a->visible = $a->quiz->resultsVisible() && ! $a->needs_grading;
            });
        $visible = $attempts->where('visible', true)->values();
        $best = $visible->groupBy('quiz_id')->map(fn (Collection $group): Attempt => $group->sortByDesc(fn (Attempt $a): int => $a->percent())->first())->values();

        $stats = [
            'classes' => $student->joinedClasses()->count(),
            'submitted' => $attempts->unique('quiz_id')->count(),
            'attempts_count' => $attempts->count(),
            'avg' => $best->isEmpty() ? 0 : (int) round($best->avg(fn (Attempt $a): int => $a->percent())),
            'best' => (int) ($best->max(fn (Attempt $a): int => $a->percent()) ?? 0),
            'passed' => $best->filter(fn (Attempt $a): bool => $a->percent() >= $a->quiz->pass_percent)->count(),
            'graded' => $best->count(),
            'perfect' => $best->filter(fn (Attempt $a): bool => $a->percent() === 100)->count(),
            'late' => $attempts->where('is_late', true)->count(),
            'pending' => $attempts->where('visible', false)->count(),
        ];
        $stats['badges'] = $this->badges($stats);
        $stats['chart'] = $visible->slice(-12)->map(fn (Attempt $a): array => ['label' => Str::limit($a->quiz->title, 17, '…'), 'value' => $a->percent()])->values()->all();
        $stats['attempts'] = $attempts->reverse()->values();

        return $stats;
    }

    /**
     * @return array<string, mixed>
     */
    public function teacher(User $teacher): array
    {
        $classes = $teacher->taughtClasses()->with('students:id')->get();
        $quizzes = $teacher->quizzes()->with(['attempts' => fn ($q) => $q->where('status', 'submitted')])->latest()->latest('id')->get();
        $submissions = $quizzes->flatMap->attempts;

        return [
            'classes' => $classes->count(),
            'students' => $classes->flatMap->students->unique('id')->count(),
            'quizzes' => $quizzes->count(),
            'by_status' => ['draft' => 0, 'published' => 0, 'closed' => 0, ...$quizzes->countBy('status')->all()],
            'submissions' => $submissions->count(),
            'avg' => $this->averagePercent($submissions),
            'pending' => $submissions->where('needs_grading', true)->count(),
            'chart' => $quizzes->filter(fn ($q) => $q->attempts->isNotEmpty())->take(8)->reverse()->map(fn ($q): array => [
                'label' => Str::limit($q->title, 17, '…'),
                'value' => $this->averagePercent($q->attempts),
                'n' => $q->attempts->count(),
            ])->values()->all(),
        ];
    }

    /**
     * Average score of fully graded attempts, as a percentage.
     *
     * @param  Collection<int, Attempt>  $attempts
     */
    public function averagePercent(Collection $attempts): int
    {
        $graded = $attempts->where('needs_grading', false)->where('max_score', '>', 0);

        return $graded->isEmpty() ? 0 : (int) round($graded->avg(fn (Attempt $a): float => $a->score / $a->max_score * 100));
    }

    /**
     * @param  array<string, mixed>  $s
     * @return list<array{icon: string, name: string, desc: string, earned: bool}>
     */
    private function badges(array $s): array
    {
        $badge = fn (string $icon, string $name, string $desc, bool $earned): array => compact('icon', 'name', 'desc', 'earned');

        return [
            $badge('ri-rocket-2-line', 'First Steps', 'Submitted your first quiz', $s['submitted'] >= 1),
            $badge('ri-fire-line', 'On Fire', 'Completed 10 quizzes', $s['submitted'] >= 10),
            $badge('ri-star-smile-line', 'Perfectionist', 'Scored 100% on a quiz', $s['perfect'] >= 1),
            $badge('ri-medal-line', 'High Achiever', 'Average of 80%+ over 3+ quizzes', $s['submitted'] >= 3 && $s['avg'] >= 80),
            $badge('ri-time-line', 'Always On Time', '5+ quizzes, never late', $s['submitted'] >= 5 && $s['late'] === 0),
            $badge('ri-team-line', 'Class Member', 'Joined 3 or more classes', $s['classes'] >= 3),
        ];
    }
}
