<?php

namespace App\Services;

use App\Models\Answer;
use App\Models\Attempt;
use App\Models\Question;
use App\Models\Quiz;
use App\Support\H;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Grading, finalising and cancelling exam attempts.
 */
class GradingService
{
    public function __construct(public Notifier $notifier) {}

    /**
     * Cut-off for a new attempt. A timed quiz always gives exactly the teacher's time limit, even if the
     * student starts just before the quiz deadline. Without a time limit, the quiz deadline applies
     * (unless late work is allowed).
     */
    public function deadlineFor(Quiz $quiz, CarbonInterface $startedAt): ?CarbonInterface
    {
        if ($quiz->time_limit_minutes) {
            return $startedAt->copy()->addMinutes($quiz->time_limit_minutes);
        }

        return $quiz->end_time && ! $quiz->allow_late && $quiz->end_time->gt($startedAt) ? $quiz->end_time->copy() : null;
    }

    /**
     * Questions arranged the way the attempt saw them (the shuffled order is stored on the attempt).
     *
     * @return Collection<int, Question>
     */
    public function questionsFor(Attempt $attempt): Collection
    {
        $all = Question::query()->where('quiz_id', $attempt->quiz_id)->with('options')
            ->orderBy('order_index')->orderBy('id')->get();
        $order = $attempt->question_order ?: [];
        $byId = $all->keyBy('id');
        $list = $order ? collect($order)->map(fn ($id) => $byId->get($id))->filter()->values() : $all->values();
        $optionOrder = $attempt->option_order ?: [];

        return $list->each(function (Question $question) use ($optionOrder): void {
            $wanted = $optionOrder[$question->id] ?? null;
            if (! $wanted) {
                return;
            }
            // Options added after the attempt started go to the end.
            $position = array_flip($wanted);
            $question->setRelation('options', $question->options->sortBy(fn ($o) => $position[$o->id] ?? PHP_INT_MAX)->values());
        });
    }

    /**
     * Points are null when a teacher has to grade the answer by hand.
     *
     * @return array{is_correct: ?bool, points: ?float}
     */
    public function autoGrade(Question $question, ?Answer $answer, float $negativeMarking): array
    {
        if ($question->type === 'short') {
            $text = $this->normalise($answer?->answer_text);
            if ($text === '') {
                return ['is_correct' => false, 'points' => 0.0];
            }
            if (trim((string) $question->model_answer) === '') {
                return ['is_correct' => null, 'points' => null];
            }
            $accepted = array_filter(array_map($this->normalise(...), explode('|', $question->model_answer)), fn (string $a): bool => $a !== '');
            $ok = in_array($text, $accepted, true);

            return ['is_correct' => $ok, 'points' => $ok ? $question->points : 0.0];
        }

        $selected = $answer?->selectedIds() ?? [];
        if (! $selected) {
            return ['is_correct' => false, 'points' => 0.0];
        }
        $correct = $question->options->where('is_correct', true)->pluck('id')->all();
        if (count($selected) === count($correct) && ! array_diff($selected, $correct)) {
            return ['is_correct' => true, 'points' => $question->points];
        }

        return ['is_correct' => false, 'points' => $negativeMarking ? -round($question->points * $negativeMarking, 2) : 0.0];
    }

    /**
     * Sums the points on an attempt and updates its score and grading flag.
     */
    public function recalculate(Attempt $attempt): void
    {
        $answers = $attempt->answers()->get()->keyBy('question_id');
        $total = 0.0;
        $max = 0.0;
        $needsGrading = false;
        foreach ($this->questionsFor($attempt) as $question) {
            $max += $question->points;
            $answer = $answers->get($question->id);
            if (! $answer || $answer->points_awarded === null) {
                if ($question->type === 'short' && $answer && $this->normalise($answer->answer_text) !== '') {
                    $needsGrading = true;
                }

                continue;
            }
            $total += $answer->points_awarded;
        }
        $attempt->update(['score' => max(0, round($total, 2)), 'max_score' => $max, 'needs_grading' => $needsGrading]);
    }

    /**
     * Closes an attempt, auto-grades it and sends notifications. Safe to call twice: only the first call acts.
     *
     * @param  string  $from  'cancelled' is used when a teacher removes a cancellation
     * @param  ?CarbonInterface  $at  the moment the work was handed in, if not now
     */
    public function finalize(Attempt $attempt, bool $auto = false, string $from = 'in_progress', ?CarbonInterface $at = null): bool
    {
        $at ??= now();
        $current = Attempt::query()->find($attempt->id);
        if (! $current || $current->status !== $from) {
            return false;
        }
        // A student who lost the connection before the end is not submitted: the exam is cancelled.
        if ($this->checkConnection($current)) {
            return false;
        }
        // Nothing counts after the timer ends, so a submission is never stamped later than the cut-off.
        $submittedAt = $current->deadline_at && $current->deadline_at->lt($at) ? $current->deadline_at : $at;

        // Claim the attempt first so a timer auto-submit and a manual submit can't both run.
        $claimed = Attempt::query()->whereKey($current->id)->where('status', $from)
            ->update(['status' => 'submitted', 'submitted_at' => $submittedAt, 'auto_submitted' => $auto]);
        if (! $claimed) {
            return false;
        }
        $current->refresh();
        $quiz = $current->quiz;

        $answers = $current->answers()->get()->keyBy('question_id');
        foreach ($this->questionsFor($current) as $question) {
            $grade = $this->autoGrade($question, $answers->get($question->id), $quiz->negative_marking);
            Answer::query()->updateOrCreate(
                ['attempt_id' => $current->id, 'question_id' => $question->id],
                ['is_correct' => $grade['is_correct'], 'points_awarded' => $grade['points']],
            );
        }

        // For timed quizzes the deadline is the last moment to start; otherwise the last moment to submit.
        $judgedAt = $quiz->time_limit_minutes ? $current->started_at : $submittedAt;
        // A new exam allowed by the teacher is never late.
        $allowedRetake = Attempt::query()->where('quiz_id', $quiz->id)->where('student_id', $current->student_id)
            ->where('attempt_number', '<', $current->attempt_number)->where('retake_until', '>=', $current->started_at)->exists();
        $current->update(['is_late' => ! $allowedRetake && $quiz->end_time && $judgedAt->gt($quiz->end_time)]);
        $this->recalculate($current);

        $score = H::score($current->score).'/'.H::score($current->max_score).' ('.$current->percent().'%)';
        $this->notifier->send(
            $quiz->teacher_id,
            "{$current->student->name} submitted \"{$quiz->title}\"",
            $current->needs_grading ? 'grading' : 'submission',
            $current->needs_grading ? 'Contains short answers waiting for your grade.' : "Score: {$score}".($current->is_late ? ' · late' : ''),
            $current->needs_grading
                ? route('teacher.attempts.show', $current->id, false)
                : route('teacher.quizzes.results', $quiz->id, false),
        );
        if (! $current->needs_grading && $quiz->resultsVisible()) {
            $this->notifier->send($current->student_id, "Result: {$quiz->title}", 'result', "You scored {$score}.", route('student.attempts.show', $current->id, false));
        }

        return true;
    }

    /**
     * Cancels an attempt because the student left the exam. Nothing is graded; the first reason wins.
     */
    public function cancel(Attempt $attempt, string $reason): bool
    {
        $claimed = Attempt::query()->whereKey($attempt->id)->where('status', 'in_progress')
            ->update(['status' => 'cancelled', 'cancel_reason' => $reason, 'cancelled_at' => now()]);
        if (! $claimed) {
            return false;
        }
        $attempt->refresh();
        $quiz = $attempt->quiz;
        $text = Attempt::reasonText($reason);
        $this->notifier->send(
            $quiz->teacher_id,
            "{$attempt->student->name}'s exam was cancelled: \"{$quiz->title}\"",
            'submission',
            $text,
            route('teacher.attempts.show', $attempt->id, false),
        );
        $this->notifier->send($attempt->student_id, "Exam cancelled: {$quiz->title}", 'result', $text, route('student.attempts.show', $attempt->id, false));

        return true;
    }

    /**
     * The student left the exam at the given time. After the timer has ended that is no longer an offence.
     */
    public function leave(Attempt $attempt, string $reason, ?CarbonInterface $at = null): void
    {
        if ($this->checkConnection($attempt)) {
            return;
        }
        $at ??= now();
        if ($attempt->deadline_at && $at->gte($attempt->deadline_at)) {
            $this->finalize($attempt, auto: true);

            return;
        }
        $this->cancel($attempt, $reason);
    }

    /**
     * Cancels the attempt if its exam page has been out of reach for too long.
     */
    public function checkConnection(Attempt $attempt): bool
    {
        return $attempt->connectionLost() && $this->cancel($attempt, 'connection_lost');
    }

    /**
     * Lets a student whose exam was cancelled by a connection problem take it again from the beginning.
     */
    public function grantRetake(Attempt $attempt): bool
    {
        if (! $attempt->canBeGrantedRetake()) {
            return false;
        }
        $until = now()->addHours((int) config('quizora.retake_window_hours'));
        $attempt->update(['retake_until' => $until]);
        $this->notifier->send(
            $attempt->student_id,
            "You can take \"{$attempt->quiz->title}\" again",
            'quiz',
            'Start it before '.H::date($until).'.',
            route('student.quizzes.show', $attempt->quiz_id, false),
        );

        return true;
    }

    /**
     * Allows a new exam for everyone in the quiz whose exam a connection problem cancelled.
     *
     * @return int how many students were given the new chance
     */
    public function grantRetakeToAll(Quiz $quiz): int
    {
        return $quiz->attempts()->awaitingRetake()->get()->filter(fn (Attempt $a): bool => $this->grantRetake($a))->count();
    }

    /**
     * Re-runs auto grading for one question on every submitted attempt, except answers graded by hand.
     */
    public function regradeQuestion(Question $question): void
    {
        $question->load('options');
        $answers = Answer::query()->where('question_id', $question->id)->whereNull('graded_by')
            ->whereIn('attempt_id', Attempt::query()->where('quiz_id', $question->quiz_id)->where('status', 'submitted')->select('id'))
            ->get();
        foreach ($answers as $answer) {
            $grade = $this->autoGrade($question, $answer, $question->quiz->negative_marking);
            $answer->update(['is_correct' => $grade['is_correct'], 'points_awarded' => $grade['points']]);
        }
        Attempt::query()->whereIn('id', $answers->pluck('attempt_id')->unique())->get()->each($this->recalculate(...));
    }

    public function recalculateQuiz(Quiz $quiz): void
    {
        $quiz->attempts()->where('status', 'submitted')->get()->each($this->recalculate(...));
    }

    private function normalise(?string $text): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', ' ', trim((string) $text)));
    }
}
