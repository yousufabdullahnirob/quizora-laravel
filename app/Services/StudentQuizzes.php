<?php

namespace App\Services;

use App\Models\Quiz;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The quizzes a student can see, each annotated with that student's own progress.
 */
class StudentQuizzes
{
    /**
     * Adds `view_state`, `my_attempts`, `my_submitted`, `my_cancelled`, `in_progress_id`, `attempts_left`
     * (null means unlimited), `can_start` and `group` (todo, upcoming, done, missed) to each quiz.
     * A cancelled attempt ends the quiz for that student until a teacher removes the cancellation or allows a
     * new exam. `retake_until` is set while such a new exam is waiting to be started.
     *
     * @return Collection<int, Quiz>
     */
    public function for(User $student, ?int $classId = null, ?int $quizId = null): Collection
    {
        $quizzes = Quiz::query()
            ->where('status', '!=', 'draft')
            ->whereIn('class_id', $student->joinedClasses()->pluck('classes.id'))
            ->when($classId, fn ($q) => $q->where('class_id', $classId))
            ->when($quizId, fn ($q) => $q->whereKey($quizId))
            ->with(['schoolClass.teacher', 'attempts' => fn ($q) => $q->where('student_id', $student->id)])
            ->withCount('questions')
            ->withSum('questions as total_points', 'points')
            ->get()
            ->sortByDesc(fn (Quiz $q): string => ($q->start_time ?? $q->created_at)->format('YmdHis'))
            ->values();

        return $quizzes->each(function (Quiz $quiz): void {
            $mine = $quiz->attempts;
            $quiz->view_state = $quiz->state();
            $excused = $mine->filter(fn ($a): bool => $a->status === 'cancelled' && $a->retake_until !== null);
            $latest = $mine->sortByDesc('attempt_number')->first();
            $grant = $latest && $quiz->status === 'published' && $latest->status === 'cancelled' && $latest->retake_until?->isFuture()
                ? $latest->retake_until : null;
            $quiz->retake_until = $grant;
            if ($grant) {
                $quiz->view_state = ['key' => 'live', 'label' => 'New chance — start before '.$grant->format('j M Y, g:i a'), 'open' => true];
            }
            // An excused attempt does not use up one of the allowed attempts.
            $quiz->my_attempts = $mine->count() - $excused->count();
            $quiz->my_submitted = $mine->where('status', 'submitted')->count();
            $quiz->my_cancelled = $mine->where('status', 'cancelled')->whereNull('retake_until')->count();
            $quiz->in_progress_id = $mine->firstWhere('status', 'in_progress')?->id;
            $quiz->attempts_left = match (true) {
                $quiz->my_cancelled > 0 => 0,
                $quiz->max_attempts === 0 => null,
                default => max(0, $quiz->max_attempts - $quiz->my_attempts),
            };
            $quiz->can_start = $quiz->view_state['open'] && $quiz->questions_count > 0
                && ($quiz->attempts_left !== 0 || $quiz->in_progress_id);
            $quiz->group = match (true) {
                (bool) $quiz->in_progress_id, (bool) $grant => 'todo',
                $quiz->view_state['key'] === 'upcoming' => 'upcoming',
                $quiz->my_submitted > 0 => 'done',
                (bool) $quiz->can_start => 'todo',
                $quiz->my_cancelled > 0 => 'done',
                default => 'missed',
            };
        });
    }
}
