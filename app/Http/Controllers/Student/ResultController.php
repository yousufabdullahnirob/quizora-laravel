<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Services\Leaderboard;
use App\Services\Stats;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class ResultController extends Controller
{
    public function index(Request $request, Stats $stats): View
    {
        return view('student.results', ['stats' => $stats->student($request->user())]);
    }

    public function leaderboard(Request $request, Leaderboard $leaderboard): View
    {
        $classes = $request->user()->joinedClasses()->orderBy('name')->get();
        $selected = $classes->firstWhere('id', (int) $request->query('class')) ?? $classes->first();
        $board = $selected ? $leaderboard->forClass($selected) : collect();

        return view('student.leaderboard', [
            'user' => $request->user(),
            'classes' => $classes,
            'selected' => $selected,
            'board' => $board,
            'me' => $board->first(fn (array $row): bool => $row['user']->id === $request->user()->id),
        ]);
    }
}
