<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\Quiz;
use App\Services\GradingService;
use App\Services\StudentQuizzes;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class QuizController extends Controller
{
    public function __construct(public StudentQuizzes $list) {}

    public function index(Request $request): View
    {
        $quizzes = $this->list->for($request->user());
        $counts = ['todo' => 0, 'upcoming' => 0, 'done' => 0, 'missed' => 0, ...$quizzes->countBy('group')->all()];
        $tab = array_key_exists((string) $request->query('tab'), $counts) ? $request->query('tab') : 'todo';
        $shown = $quizzes->where('group', $tab);
        if ($tab === 'todo') {
            $shown = $shown->sortBy(fn (Quiz $q): int => $q->end_time?->getTimestamp() ?? PHP_INT_MAX);
        } elseif ($tab === 'upcoming') {
            $shown = $shown->sortBy('start_time');
        }

        return view('student.quizzes.index', ['quizzes' => $shown->values(), 'tab' => $tab, 'counts' => $counts]);
    }

    public function show(Request $request, int $quiz): View
    {
        $quiz = $this->accessible($request, $quiz);

        return view('student.quizzes.show', [
            'quiz' => $quiz,
            'attempts' => $quiz->attempts->sortByDesc('attempt_number'),
            'visible' => $quiz->resultsVisible(),
        ]);
    }

    public function start(Request $request, GradingService $grading, int $quiz): RedirectResponse
    {
        $quiz = $this->accessible($request, $quiz);
        $back = redirect()->route('student.quizzes.show', $quiz->id);

        if ($quiz->in_progress_id) {
            $current = Attempt::query()->findOrFail($quiz->in_progress_id);
            if ($grading->checkConnection($current)) {
                return redirect()->route('student.attempts.show', $current->id);
            }
            if ($current->isExpired()) {
                $grading->finalize($current, auto: true);

                return redirect()->route('student.attempts.show', $current->id)->with('info', 'Your previous attempt ran out of time and was submitted automatically.');
            }

            return redirect()->route('student.attempts.take', $current->id);
        }
        if ($quiz->my_cancelled) {
            return $back->with('error', 'Your exam was cancelled, so you cannot take this quiz again. Contact your teacher.');
        }
        if (! $quiz->view_state['open']) {
            return $back->with('error', "This quiz isn't open right now ({$quiz->view_state['label']}).");
        }
        if (! $quiz->questions_count) {
            return $back->with('error', 'This quiz has no questions yet.');
        }
        if ($quiz->attempts_left === 0) {
            return $back->with('error', "You've used all your attempts for this quiz.");
        }

        $questions = $quiz->questions()->with('options')->get();
        $startedAt = now()->startOfSecond();
        $optionOrder = [];
        if ($quiz->shuffle_options) {
            foreach ($questions->whereIn('type', ['mcq', 'multi']) as $question) {
                $optionOrder[$question->id] = $question->options->pluck('id')->shuffle()->all();
            }
        }
        $deadline = $grading->deadlineFor($quiz, $startedAt);
        // An untimed new exam allowed after the quiz deadline still has to end somewhere.
        if (! $deadline && $quiz->retake_until && $quiz->end_time && ! $quiz->allow_late) {
            $deadline = $quiz->retake_until;
        }
        try {
            $attempt = Attempt::query()->create([
                'quiz_id' => $quiz->id,
                'student_id' => $request->user()->id,
                'attempt_number' => (int) $quiz->attempts->max('attempt_number') + 1,
                'question_order' => ($quiz->shuffle_questions ? $questions->shuffle() : $questions)->pluck('id')->values()->all(),
                'option_order' => $optionOrder,
                'started_at' => $startedAt,
                'deadline_at' => $deadline,
                'max_score' => $questions->sum('points'),
            ]);
        } catch (UniqueConstraintViolationException) {
            return $back->with('info', 'Your attempt is already starting.');
        }

        return redirect()->route('student.attempts.take', $attempt->id);
    }

    private function accessible(Request $request, int $id): Quiz
    {
        return $this->list->for($request->user(), quizId: $id)->first() ?? abort(404);
    }
}
