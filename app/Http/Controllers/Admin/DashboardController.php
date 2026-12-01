<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\Quiz;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\ServerUptime;
use App\Services\Stats;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Everything on the platform at a glance.
 */
class DashboardController extends Controller
{
    public function __invoke(Stats $stats, ServerUptime $uptime): View
    {
        $users = User::query()->selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role');
        $quizzes = Quiz::query()->with(['schoolClass', 'teacher'])->get();
        $attemptCounts = Attempt::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $submitted = Attempt::query()->where('status', 'submitted')
            ->get(['id', 'quiz_id', 'student_id', 'score', 'max_score', 'needs_grading', 'submitted_at']);
        $byQuiz = $submitted->groupBy('quiz_id');
        $attemptsFor = fn (Collection $quizIds): Collection => $quizIds->flatMap(fn (int $id) => $byQuiz->get($id, collect()));

        $teachers = User::query()->where('role', User::ROLE_TEACHER)->with(['taughtClasses.students:id', 'quizzes:id,teacher_id'])->orderBy('name')->get()
            ->map(fn (User $t): array => [
                'user' => $t,
                'classes' => $t->taughtClasses->count(),
                'students' => $t->taughtClasses->flatMap->students->unique('id')->count(),
                'quizzes' => $t->quizzes->count(),
                'submissions' => $attemptsFor($t->quizzes->pluck('id'))->count(),
                'avg' => $stats->averagePercent($attemptsFor($t->quizzes->pluck('id'))),
            ]);
        $classes = SchoolClass::query()->with(['teacher', 'quizzes:id,class_id'])->withCount('students')->orderBy('name')->get()
            ->map(fn (SchoolClass $c): array => [
                'class' => $c,
                'quizzes' => $c->quizzes->count(),
                'submissions' => $attemptsFor($c->quizzes->pluck('id'))->count(),
                'avg' => $stats->averagePercent($attemptsFor($c->quizzes->pluck('id'))),
            ]);

        $perDay = $submitted->filter(fn (Attempt $a): bool => $a->submitted_at->gte(today()->subDays(13)))
            ->countBy(fn (Attempt $a): string => $a->submitted_at->toDateString());

        return view('admin.dashboard', [
            'monitorRunning' => $uptime->monitorRunning(),
            'users' => ['student' => 0, 'teacher' => 0, 'admin' => 0, ...$users->all()],
            'blocked' => User::query()->where('is_blocked', true)->count(),
            'newThisWeek' => User::query()->where('created_at', '>=', now()->subWeek())->count(),
            'classCount' => $classes->count(),
            'quizStatus' => ['draft' => 0, 'published' => 0, 'closed' => 0, ...$quizzes->countBy('status')->all()],
            'attemptStatus' => ['in_progress' => 0, 'submitted' => 0, 'cancelled' => 0, ...$attemptCounts->all()],
            'average' => $stats->averagePercent($submitted),
            'pendingGrading' => $submitted->where('needs_grading', true)->count(),
            'liveQuizzes' => $quizzes->filter(fn (Quiz $q): bool => in_array($q->state()['key'], ['live', 'late'], true))->values(),
            'running' => Attempt::query()->where('status', 'in_progress')->with(['student', 'quiz.schoolClass'])->orderBy('deadline_at')->limit(50)->get(),
            'recent' => Attempt::query()->where('status', '!=', 'in_progress')->with(['student', 'quiz.schoolClass'])
                ->orderByRaw('coalesce(submitted_at, cancelled_at) desc')->limit(10)->get(),
            'newUsers' => User::query()->latest()->latest('id')->limit(6)->get(),
            'teachers' => $teachers,
            'classes' => $classes,
            'submissionChart' => collect(range(13, 0))->map(function (int $daysAgo) use ($perDay): array {
                $day = today()->subDays($daysAgo);

                return ['label' => $day->format('j M'), 'value' => $perDay->get($day->toDateString(), 0)];
            }),
            'classChart' => $classes->where('submissions', '>', 0)->sortByDesc('avg')->take(8)
                ->map(fn (array $row): array => ['label' => Str::limit($row['class']->name, 17, '…'), 'value' => $row['avg']])->values(),
        ]);
    }
}
