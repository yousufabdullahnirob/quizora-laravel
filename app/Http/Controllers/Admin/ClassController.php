<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SchoolClass;
use App\Services\Leaderboard;
use Illuminate\Contracts\View\View;

class ClassController extends Controller
{
    public function index(): View
    {
        return view('admin.classes.index', [
            'classes' => SchoolClass::query()->with('teacher')->withCount(['students', 'quizzes'])->latest()->latest('id')->paginate(25),
        ]);
    }

    public function show(SchoolClass $class, Leaderboard $leaderboard): View
    {
        return view('admin.classes.show', [
            'class' => $class->load('teacher'),
            // The admin sees every member, ranked by released results.
            'board' => $leaderboard->forClass($class),
            'quizzes' => $class->quizzes()->withCount(['questions', 'attempts as submissions_count' => fn ($q) => $q->where('status', 'submitted')])->latest()->latest('id')->get(),
            'announcements' => $class->announcements()->latest()->latest('id')->limit(20)->get(),
        ]);
    }
}
