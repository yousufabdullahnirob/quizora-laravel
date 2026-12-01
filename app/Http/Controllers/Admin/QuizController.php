<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Quiz;
use App\Services\GradingService;
use App\Services\QuizReport;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class QuizController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $status = in_array($request->query('status'), ['draft', 'published', 'closed'], true) ? $request->query('status') : '';

        return view('admin.quizzes.index', [
            'q' => $search,
            'status' => $status,
            'quizzes' => Quiz::query()->with(['schoolClass', 'teacher'])
                ->withCount(['questions', 'attempts as submissions_count' => fn ($a) => $a->where('status', 'submitted')])
                ->when($status, fn (Builder $query) => $query->where('status', $status))
                ->when($search !== '', fn (Builder $query) => $query->whereLike('title', "%{$search}%"))
                ->latest()->latest('id')->paginate(25)->withQueryString(),
        ]);
    }

    public function show(Quiz $quiz, QuizReport $report): View
    {
        return view('admin.quizzes.show', [
            'quiz' => $quiz->load(['schoolClass', 'teacher']),
            ...$report->results($quiz),
            'analysis' => $report->questionAnalysis($quiz),
            'awaiting' => $quiz->attempts()->awaitingRetake()->with('student')->get(),
        ]);
    }

    public function retakeAll(Quiz $quiz, GradingService $grading): RedirectResponse
    {
        $back = redirect()->route('admin.quizzes.show', $quiz->id);
        if ($quiz->status !== 'published') {
            return $back->with('error', 'The quiz is not published. Its teacher has to reopen it first.');
        }
        $count = $grading->grantRetakeToAll($quiz);

        return $count
            ? $back->with('success', $count.' '.Str::plural('student', $count).' can now take the exam again.')
            : $back->with('info', 'No exam is waiting for a new chance.');
    }
}
