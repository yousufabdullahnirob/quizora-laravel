<?php

namespace App\Http\Controllers;

use App\Models\Quiz;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ScheduleController extends Controller
{
    /**
     * Quizzes from the last week and everything coming up, grouped by day.
     */
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $from = now()->subWeek();
        $days = Quiz::query()->with('schoolClass')->where('status', '!=', 'draft')
            ->when($user->isTeacher(), fn (Builder $q) => $q->where('teacher_id', $user->id))
            ->when($user->isStudent(), fn (Builder $q) => $q->whereIn('class_id', $user->joinedClasses()->pluck('classes.id')))
            ->where(fn (Builder $q) => $q->whereRaw('coalesce(start_time, end_time, created_at) >= ?', [$from])->orWhere('end_time', '>=', $from))
            ->orderByRaw('coalesce(start_time, end_time, created_at)')
            ->limit(200)->get()
            ->groupBy(fn (Quiz $q): string => ($q->start_time ?? $q->end_time ?? $q->created_at)->toDateString());

        return view('shared.schedule', ['days' => $days, 'user' => $user]);
    }
}
