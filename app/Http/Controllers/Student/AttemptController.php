<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Answer;
use App\Models\Attempt;
use App\Models\Question;
use App\Services\GradingService;
use App\Services\Notifier;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class AttemptController extends Controller
{
    /** Reasons the exam page itself may report. */
    private const CLIENT_REASONS = ['tab_hidden', 'focus_lost', 'fullscreen_exit', 'page_left', 'connection_lost', 'screenshot'];

    public function __construct(public GradingService $grading) {}

    public function take(Request $request, int $attempt): Response|RedirectResponse
    {
        $attempt = $this->own($request, $attempt);
        $review = redirect()->route('student.attempts.show', $attempt->id);
        if ($attempt->status !== 'in_progress') {
            return $review;
        }
        if ($attempt->isExpired()) {
            $this->grading->finalize($attempt, auto: true);

            return $review->with('info', "Time's up! Your answers were submitted automatically.");
        }
        // The exam page can be used once. Loading it again after the exam began cancels the attempt.
        if ($attempt->exam_token) {
            $this->grading->cancel($attempt, 'reopened');

            return $review;
        }

        // No question is sent yet: they arrive only once the student has entered the exam.
        return response()->view('student.attempts.take', [
            'attempt' => $attempt,
            'questionCount' => $this->grading->questionsFor($attempt)->count(),
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * The student pressed "Enter exam": the questions are handed over and the exam page cannot be loaded again.
     */
    public function begin(Request $request, int $attempt): JsonResponse
    {
        $attempt = $this->own($request, $attempt);
        $token = $request->validate(['token' => ['required', 'string', 'max:40']])['token'];
        if ($attempt->status === 'in_progress' && $attempt->isExpired()) {
            $this->grading->finalize($attempt, auto: true);
        }
        // The same token may be sent again if the first reply got lost on a bad connection.
        Attempt::query()->whereKey($attempt->id)->where('status', 'in_progress')->whereNull('exam_token')->update(['exam_token' => $token]);
        $attempt->refresh();
        if ($attempt->status === 'in_progress' && $attempt->exam_token === $token) {
            $attempt->markSeen();

            // Correct answers are never sent while the exam is running: the view prints question text only.
            return response()->json(['ok' => true, 'questions' => view('student.attempts.questions', [
                'questions' => $this->grading->questionsFor($attempt),
                'saved' => $attempt->answers()->get()->keyBy('question_id'),
            ])->render()])->header('Cache-Control', 'no-store');
        }
        $this->grading->cancel($attempt, 'reopened');

        return response()->json(['ok' => false, 'redirect' => route('student.attempts.show', $attempt->id, false)]);
    }

    /**
     * The exam page checking in, so the server knows the student is still connected.
     */
    public function ping(Request $request, int $attempt): JsonResponse
    {
        $attempt = $this->own($request, $attempt);
        if ($attempt->status === 'in_progress' && $attempt->isExpired((int) config('quizora.grace_seconds'))) {
            $this->grading->finalize($attempt, auto: true);
            $attempt->refresh();
        }
        if ($attempt->status !== 'in_progress') {
            return response()->json(['ok' => false, 'redirect' => route('student.attempts.show', $attempt->id, false)]);
        }
        $attempt->markSeen();

        // The deadline moves when lost server time is given back, so the page is told each time.
        return response()->json(['ok' => true, 'deadline' => $attempt->deadline_at?->getTimestampMs(), 'now' => now()->getTimestampMs()]);
    }

    /**
     * The student asks the teacher for a new chance after a connection problem.
     */
    public function requestRetake(Request $request, Notifier $notifier, int $attempt): RedirectResponse
    {
        $attempt = $this->own($request, $attempt);
        $back = redirect()->route('student.attempts.show', $attempt->id);
        if (! $attempt->canBeGrantedRetake() || $attempt->retake_requested_at) {
            return $back;
        }
        $attempt->update(['retake_requested_at' => now()]);
        $notifier->send(
            $attempt->quiz->teacher_id,
            "{$request->user()->name} asks for a new chance: \"{$attempt->quiz->title}\"",
            'submission',
            'The exam was cancelled because the internet connection was lost.',
            route('teacher.attempts.show', $attempt->id, false),
        );

        return $back->with('success', 'Your request was sent to your teacher.');
    }

    public function violation(Request $request, int $attempt): JsonResponse
    {
        $attempt = $this->own($request, $attempt);
        $data = $request->validate(['reason' => ['required', Rule::in(self::CLIENT_REASONS)], 'ago' => ['nullable', 'numeric']]);
        // The lock applies as soon as the exam page is open, even before "Enter exam" is pressed.
        if ($attempt->status === 'in_progress') {
            // `ago` (milliseconds) covers reports that were delayed because the device was offline.
            $ago = (int) min(max(0, (float) ($data['ago'] ?? 0)), 86400000);
            $this->grading->leave($attempt, $data['reason'], now()->subMilliseconds($ago));
        }

        return response()->json(['ok' => true, 'redirect' => route('student.attempts.show', $attempt->id, false)]);
    }

    public function answer(Request $request, int $attempt): JsonResponse
    {
        $attempt = $this->own($request, $attempt);
        $submitted = ['submitted' => true, 'redirect' => route('student.attempts.show', $attempt->id, false)];
        if ($attempt->status !== 'in_progress') {
            return response()->json($submitted);
        }
        if ($attempt->isExpired((int) config('quizora.grace_seconds'))) {
            $this->grading->finalize($attempt, auto: true);

            return response()->json($submitted);
        }
        if (! $attempt->exam_token) {
            return response()->json(['error' => 'Exam not started'], 409);
        }
        $question = $this->grading->questionsFor($attempt)->firstWhere('id', (int) $request->input('question_id'));
        if (! $question) {
            return response()->json(['error' => 'Unknown question'], 400);
        }
        $this->save($attempt, $question, $request->input('selected'), $request->input('text'), $request->has('flagged') ? $request->boolean('flagged') : null);
        $attempt->markSeen();

        return response()->json(['ok' => true]);
    }

    public function submit(Request $request, int $attempt): RedirectResponse
    {
        $attempt = $this->own($request, $attempt);
        $review = redirect()->route('student.attempts.show', $attempt->id);
        if ($attempt->status !== 'in_progress') {
            return $review;
        }
        if (! $attempt->exam_token && ! $attempt->isExpired()) {
            return redirect()->route('student.attempts.take', $attempt->id);
        }
        // Save whatever the form carried (a fallback in case some autosaves failed), unless time is over.
        if (! $attempt->isExpired((int) config('quizora.grace_seconds'))) {
            $given = (array) $request->input('ans', []);
            foreach ($this->grading->questionsFor($attempt) as $question) {
                $value = $given["q{$question->id}"] ?? null;
                if ($value !== null) {
                    $this->save($attempt, $question, $value, $value);
                }
            }
        }
        $auto = $request->input('auto') === '1';
        if ($this->grading->finalize($attempt, auto: $auto)) {
            $review->with('success', $auto ? "Time's up — your quiz was submitted." : 'Quiz submitted');
        }

        return $review;
    }

    public function show(Request $request, int $attempt): View|RedirectResponse
    {
        $attempt = $this->own($request, $attempt);
        if ($attempt->status === 'in_progress') {
            return redirect()->route('student.attempts.take', $attempt->id);
        }
        // A cancelled exam shows only the reason, never the questions or correct answers.
        if ($attempt->status === 'cancelled') {
            return view('student.attempts.cancelled', ['attempt' => $attempt]);
        }
        $visible = $attempt->quiz->resultsVisible();

        return view('student.attempts.show', [
            'attempt' => $attempt,
            'visible' => $visible,
            'questions' => $visible ? $this->grading->questionsFor($attempt) : collect(),
            'answers' => $attempt->answers()->get()->keyBy('question_id'),
        ]);
    }

    /**
     * The student's own attempt. One that has been out of reach for too long is cancelled first.
     */
    private function own(Request $request, int $id): Attempt
    {
        $attempt = $request->user()->attempts()->with('quiz.schoolClass')->findOrFail($id);
        $this->grading->checkConnection($attempt);

        return $attempt;
    }

    /**
     * Stores one answer, keeping only option ids that belong to the question.
     */
    private function save(Attempt $attempt, Question $question, mixed $selected, mixed $text, ?bool $flagged = null): void
    {
        $isShort = $question->type === 'short';
        $ids = [];
        if (! $isShort) {
            $valid = $question->options->pluck('id')->all();
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) $selected), fn (int $id): bool => in_array($id, $valid, true))));
            if ($question->type !== 'multi') {
                $ids = array_slice($ids, 0, 1);
            }
        }
        $answerText = $isShort && is_string($text) ? mb_substr(trim($text), 0, 5000) : '';

        Answer::query()->updateOrCreate(
            ['attempt_id' => $attempt->id, 'question_id' => $question->id],
            [
                'selected_options' => $ids ? implode(',', $ids) : null,
                'answer_text' => $answerText === '' ? null : $answerText,
                ...($flagged === null ? [] : ['flagged' => $flagged]),
            ],
        );
    }
}
