<?php

namespace App\Services;

use App\Models\Attempt;
use App\Models\Quiz;
use App\Support\H;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Work done every minute: quiz reminders, "now live" alerts, deadline warnings, result releases and closing
 * attempts whose time has run out.
 */
class Reminders
{
    public function __construct(public Notifier $notifier, public GradingService $grading, public ServerUptime $uptime) {}

    public function run(): void
    {
        $now = now();
        $this->startingSoon($now->copy()->addMinutes(10), ['reminder_10_sent' => true, 'reminder_60_sent' => true], 'reminder_10_sent');
        $this->startingSoon($now->copy()->addMinutes(60), ['reminder_60_sent' => true], 'reminder_60_sent');

        $this->published()->where('live_notified', false)
            ->where(fn (Builder $q) => $q->whereNull('start_time')->orWhere('start_time', '<=', $now))
            ->where(fn (Builder $q) => $q->whereNull('end_time')->orWhere('end_time', '>', $now))
            ->get()->each(function (Quiz $quiz): void {
                $quiz->update(['live_notified' => true]);
                $body = $quiz->end_time ? ($quiz->time_limit_minutes ? 'Start' : 'Submit').' before '.H::time($quiz->end_time).'.' : 'Good luck!';
                $this->notifier->send($this->members($quiz), "\"{$quiz->title}\" is live now", 'quiz', $body, $this->link($quiz));
            });

        $this->published()->where('deadline_reminder_sent', false)
            ->where(fn (Builder $q) => $q->whereNull('start_time')->orWhere('start_time', '<=', $now))
            ->where('end_time', '>', $now)->where('end_time', '<=', $now->copy()->addMinutes(60))
            ->get()->each(function (Quiz $quiz): void {
                $quiz->update(['deadline_reminder_sent' => true]);
                // Students whose exam was cancelled cannot take it again, so they are not reminded either.
                $done = $quiz->attempts()->where(fn (Builder $q) => $q->where('status', 'submitted')
                    ->orWhere(fn (Builder $c) => $c->where('status', 'cancelled')->whereNull('retake_until')))->pluck('student_id');
                $what = $quiz->time_limit_minutes ? 'last start is' : 'is due';
                $this->notifier->send(
                    $this->members($quiz)->diff($done),
                    "\"{$quiz->title}\" {$what} in {$this->minutesUntil($quiz->end_time)} min",
                    'deadline',
                    "You haven't submitted yet.",
                    $this->link($quiz),
                    email: true,
                );
            });

        // Results released once nobody can still be answering.
        Quiz::query()->whereIn('status', ['published', 'closed'])->where('show_results', 'after_deadline')
            ->where('results_notified', false)->where('end_time', '<=', $now)->get()
            ->filter(fn (Quiz $quiz): bool => $quiz->resultsReleaseAt()->lte($now))
            ->each(function (Quiz $quiz): void {
                $quiz->update(['results_notified' => true]);
                $this->notifier->send(
                    $quiz->attempts()->where('status', 'submitted')->distinct()->pluck('student_id'),
                    "Results are out: \"{$quiz->title}\"",
                    'result',
                    'Tap to see your score and the correct answers.',
                    route('student.results', absolute: false),
                    email: true,
                );
            });

        // While our own server is unavailable no exam is closed: the lost time is returned when it is back.
        if ($this->uptime->isDown()) {
            return;
        }

        // Cancel exams whose page has gone silent (internet switched off, browser killed).
        Attempt::query()->where('status', 'in_progress')
            ->where('last_seen_at', '<', $now->copy()->subSeconds((int) config('quizora.connection_timeout_seconds')))
            ->get()->each(fn (Attempt $attempt) => $this->grading->checkConnection($attempt));

        // Close attempts whose time has run out (browser closed, battery died). The grace period lets the
        // exam page's own auto-submit arrive first.
        Attempt::query()->where('status', 'in_progress')->whereNotNull('deadline_at')
            ->where('deadline_at', '<=', $now->copy()->subSeconds((int) config('quizora.grace_seconds')))
            ->get()->each(fn (Attempt $attempt) => $this->grading->finalize($attempt, auto: true));
    }

    /**
     * @param  array<string, bool>  $flags
     */
    private function startingSoon(CarbonInterface $until, array $flags, string $unsent): void
    {
        $this->published()->where($unsent, false)->where('start_time', '>', now())->where('start_time', '<=', $until)
            ->get()->each(function (Quiz $quiz) use ($flags): void {
                $quiz->update($flags);
                $this->notifier->send(
                    $this->members($quiz),
                    "\"{$quiz->title}\" starts in {$this->minutesUntil($quiz->start_time)} min",
                    'reminder',
                    'It opens at '.H::time($quiz->start_time).'.',
                    $this->link($quiz),
                    email: true,
                );
            });
    }

    /**
     * @return Builder<Quiz>
     */
    private function published(): Builder
    {
        return Quiz::query()->where('status', 'published');
    }

    /**
     * @return Collection<int, int>
     */
    private function members(Quiz $quiz): Collection
    {
        return $quiz->schoolClass->students()->pluck('users.id');
    }

    private function minutesUntil(CarbonInterface $date): int
    {
        return max(1, (int) round(now()->diffInSeconds($date) / 60));
    }

    private function link(Quiz $quiz): string
    {
        return route('student.quizzes.show', $quiz->id, false);
    }
}
