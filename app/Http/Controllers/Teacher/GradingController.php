<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Answer;
use App\Models\Attempt;
use App\Services\GradingService;
use App\Services\Notifier;
use App\Support\H;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class GradingController extends Controller
{
    public function __construct(public GradingService $grading) {}

    public function index(Request $request): View
    {
        return view('teacher.grading.index', [
            'pending' => $this->pending($request)->with(['student', 'quiz.schoolClass'])->get(),
        ]);
    }

    public function show(Request $request, int $attempt): View
    {
        $attempt = $this->own($request, $attempt);

        return view('teacher.grading.show', [
            'attempt' => $attempt,
            'questions' => $this->grading->questionsFor($attempt),
            'answers' => $attempt->answers()->get()->keyBy('question_id'),
            'nextId' => $this->pending($request)->whereKeyNot($attempt->id)->value('id'),
        ]);
    }

    /**
     * The teacher forgives a cancellation (a phone call, a flat battery): the saved answers are graded.
     */
    public function restore(Request $request, int $attempt): RedirectResponse
    {
        $attempt = $this->own($request, $attempt);
        $restored = $attempt->status === 'cancelled' && $this->grading->finalize($attempt, from: 'cancelled', at: $attempt->cancelled_at);

        return redirect()->route('teacher.attempts.show', $attempt->id)->with(
            $restored ? 'success' : 'error',
            $restored ? 'Cancellation removed. The saved answers were submitted and graded.' : 'This attempt is not cancelled.',
        );
    }

    /**
     * Allows a new exam after a connection problem.
     */
    public function retake(Request $request, int $attempt): RedirectResponse
    {
        $attempt = $this->own($request, $attempt);
        $granted = $this->grading->grantRetake($attempt);

        return redirect()->route('teacher.attempts.show', $attempt->id)->with(
            $granted ? 'success' : 'error',
            $granted ? "{$attempt->student->name} can now take the exam again." : 'A new exam can be allowed once, and only after a connection problem.',
        );
    }

    public function grade(Request $request, Notifier $notifier, int $attempt): RedirectResponse
    {
        $attempt = $this->own($request, $attempt);
        $back = redirect()->route('teacher.attempts.show', $attempt->id);
        if ($attempt->status !== 'submitted') {
            return $back->with('error', $attempt->status === 'cancelled' ? 'This attempt is cancelled.' : 'This attempt is still in progress.');
        }
        $data = $request->validate([
            'points' => ['array'], 'points.*' => ['nullable', 'numeric'],
            'feedback' => ['array'], 'feedback.*' => ['nullable', 'string', 'max:500'],
        ]);
        $wasPending = $attempt->needs_grading;

        foreach ($this->grading->questionsFor($attempt) as $question) {
            $raw = $data['points']["q{$question->id}"] ?? null;
            $feedback = $data['feedback']["q{$question->id}"] ?? null;
            $answer = Answer::query()->firstOrNew(['attempt_id' => $attempt->id, 'question_id' => $question->id]);
            if ($raw === null) {
                if ($feedback !== null && $answer->exists) {
                    $answer->update(['feedback' => $feedback]);
                }

                continue;
            }
            $points = round(max(-$question->points, min($question->points, (float) $raw)), 2);
            // Only a changed score counts as graded by hand, so untouched auto grades can still be re-graded.
            if (! $answer->exists || $answer->points_awarded === null || abs($answer->points_awarded - $points) > 0.001) {
                $answer->fill(['points_awarded' => $points, 'is_correct' => $points >= $question->points, 'graded_by' => $request->user()->id, 'graded_at' => now()]);
            }
            $answer->feedback = $feedback;
            $answer->save();
        }
        $this->grading->recalculate($attempt);
        $score = H::score($attempt->score).'/'.H::score($attempt->max_score);

        if ($wasPending && ! $attempt->needs_grading && $attempt->quiz->resultsVisible()) {
            $notifier->send($attempt->student_id, "Graded: \"{$attempt->quiz->title}\"", 'result', "You scored {$score} ({$attempt->percent()}%).", route('student.attempts.show', $attempt->id, false));
        }
        if ($request->filled('next') && ! $attempt->needs_grading) {
            $back = redirect()->route('teacher.attempts.show', (int) $request->input('next'));
        }

        return $back->with('success', $attempt->needs_grading ? 'Saved. Some answers still need a grade.' : "Grades saved — {$score}");
    }

    /**
     * Submitted attempts of this teacher's quizzes that still need a grade, oldest first.
     *
     * @return Builder<Attempt>
     */
    private function pending(Request $request): Builder
    {
        return Attempt::query()->where('status', 'submitted')->where('needs_grading', true)
            ->whereRelation('quiz', 'teacher_id', $request->user()->id)->orderBy('submitted_at');
    }

    private function own(Request $request, int $id): Attempt
    {
        return Attempt::query()->whereRelation('quiz', 'teacher_id', $request->user()->id)->with(['quiz.schoolClass', 'student'])->findOrFail($id);
    }
}
