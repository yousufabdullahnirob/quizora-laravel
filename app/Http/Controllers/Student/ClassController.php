<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\SchoolClass;
use App\Services\Leaderboard;
use App\Services\Notifier;
use App\Services\StudentQuizzes;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ClassController extends Controller
{
    public function index(Request $request): View
    {
        return view('student.classes.index', [
            'classes' => $request->user()->joinedClasses()->with('teacher')
                ->withCount(['students', 'quizzes' => fn ($q) => $q->where('status', '!=', 'draft')])
                ->orderByPivot('joined_at', 'desc')->get(),
        ]);
    }

    public function join(Request $request, Notifier $notifier): RedirectResponse
    {
        $code = mb_strtoupper((string) preg_replace('/\s+/', '', (string) $request->input('code')));
        $class = $code === '' ? null : SchoolClass::query()->where('join_code', $code)->first();
        if (! $class) {
            return redirect()->route('student.classes')->with('error', 'No class found with that code. Check it with your teacher.');
        }
        $student = $request->user();
        $joined = $student->joinedClasses()->syncWithoutDetaching([$class->id])['attached'];
        if (! $joined) {
            return redirect()->route('student.classes.show', $class->id)->with('info', "You're already in \"{$class->name}\".");
        }
        $notifier->send($class->teacher_id, "{$student->name} joined \"{$class->name}\"", 'class', link: route('teacher.classes.show', $class->id, false));

        return redirect()->route('student.classes.show', $class->id)->with('success', "You joined \"{$class->name}\"");
    }

    public function leave(Request $request, int $class): RedirectResponse
    {
        $request->user()->joinedClasses()->detach($class);

        return redirect()->route('student.classes')->with('success', 'You left the class.');
    }

    public function show(Request $request, StudentQuizzes $list, Leaderboard $leaderboard, int $class): View
    {
        $class = $request->user()->joinedClasses()->with('teacher')->findOrFail($class);
        $board = $leaderboard->forClass($class);

        return view('student.classes.show', [
            'class' => $class,
            'quizzes' => $list->for($request->user(), $class->id),
            'announcements' => $class->announcements()->latest()->latest('id')->limit(20)->get(),
            'board' => $board->whereNotNull('rank')->take(5),
            'me' => $board->first(fn (array $row): bool => $row['user']->id === $request->user()->id),
        ]);
    }
}
