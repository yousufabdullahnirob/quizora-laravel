<?php

namespace App\Http\Middleware;

use App\Models\Attempt;
use App\Services\GradingService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ExamLock
{
    public function __construct(public GradingService $grading) {}

    /**
     * While an exam is running the student may only be on the exam page. Opening any other page (same
     * browser, another tab or another device) cancels the attempt.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        // Only real page visits count, not background requests for data or files.
        if ($user?->isStudent() && $request->isMethod('GET') && str_contains((string) $request->header('Accept'), 'text/html')) {
            Attempt::query()->where('student_id', $user->id)->where('status', 'in_progress')->get()
                ->reject(fn (Attempt $a): bool => $request->path() === "student/attempts/{$a->id}/take")
                ->each(fn (Attempt $a) => $this->grading->leave($a, 'other_page'));
        }

        return $next($request);
    }
}
