<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Services\GradingService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AttemptController extends Controller
{
    public function __construct(public GradingService $grading) {}

    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), ['in_progress', 'submitted', 'cancelled'], true) ? $request->query('status') : '';

        return view('admin.attempts.index', [
            'status' => $status,
            'counts' => Attempt::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'attempts' => Attempt::query()->with(['student', 'quiz.schoolClass', 'quiz.teacher'])
                ->when($status, fn (Builder $query) => $query->where('status', $status))
                ->orderByDesc('started_at')->orderByDesc('id')->paginate(30)->withQueryString(),
        ]);
    }

    public function show(Attempt $attempt): View
    {
        return view('admin.attempts.show', [
            'attempt' => $attempt->load(['student', 'quiz.schoolClass', 'quiz.teacher']),
            'questions' => $this->grading->questionsFor($attempt),
            'answers' => $attempt->answers()->get()->keyBy('question_id'),
        ]);
    }

    public function retake(Attempt $attempt): RedirectResponse
    {
        $granted = $this->grading->grantRetake($attempt);

        return redirect()->route('admin.attempts.show', $attempt->id)->with(
            $granted ? 'success' : 'error',
            $granted ? "{$attempt->student->name} can now take the exam again." : 'A new exam can be allowed once, and only after a connection problem.',
        );
    }

    public function restore(Attempt $attempt): RedirectResponse
    {
        $restored = $attempt->status === 'cancelled' && $this->grading->finalize($attempt, from: 'cancelled', at: $attempt->cancelled_at);

        return redirect()->route('admin.attempts.show', $attempt->id)->with(
            $restored ? 'success' : 'error',
            $restored ? 'Cancellation removed. The saved answers were submitted and graded.' : 'This attempt is not cancelled.',
        );
    }
}
