<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\Quiz;
use App\Services\Stats;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(Request $request, Stats $stats): View
    {
        $teacher = $request->user();
        $published = $teacher->quizzes()->where('status', 'published')
            ->with(['schoolClass' => fn ($q) => $q->withCount('students')])
            ->withCount(['attempts as submitted_count' => fn ($q) => $q->where('status', 'submitted')->select(DB::raw('count(distinct student_id)'))])
            ->latest()->latest('id')->limit(30)->get();
        $mine = fn () => Attempt::query()->where('status', 'submitted')->whereRelation('quiz', 'teacher_id', $teacher->id);

        return view('teacher.dashboard', [
            'user' => $teacher,
            'stats' => $stats->teacher($teacher),
            'live' => $published->filter(fn (Quiz $q): bool => in_array($q->state()['key'], ['live', 'late'], true))->take(6),
            'upcoming' => $published->filter(fn (Quiz $q): bool => $q->state()['key'] === 'upcoming')->sortBy('start_time')->take(5),
            'recent' => $mine()->with(['student', 'quiz'])->latest('submitted_at')->limit(8)->get(),
            'todayCount' => $mine()->where('submitted_at', '>=', today())->count(),
        ]);
    }
}
