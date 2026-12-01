<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Services\Stats;
use App\Services\StudentQuizzes;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request, Stats $stats, StudentQuizzes $list): View
    {
        $student = $request->user();
        $numbers = $stats->student($student);
        $quizzes = $list->for($student);
        $todo = $quizzes->where('group', 'todo')->sortBy(fn ($q): int => $q->end_time?->getTimestamp() ?? PHP_INT_MAX)->values();
        $upcoming = $quizzes->where('group', 'upcoming')->sortBy('start_time')->values();

        return view('student.dashboard', [
            'user' => $student,
            'stats' => $numbers,
            'todo' => $todo->take(6),
            'upcoming' => $upcoming->take(5),
            'next' => $upcoming->first(),
            'hasClasses' => $student->joinedClasses()->exists(),
            'missed' => $quizzes->where('group', 'missed')->count(),
            'announcements' => Announcement::query()->whereIn('class_id', $student->joinedClasses()->pluck('classes.id'))
                ->with('schoolClass')->latest()->latest('id')->limit(4)->get(),
            'recent' => $numbers['attempts']->where('visible', true)->take(5),
        ]);
    }
}
