<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Quiz;
use App\Services\Notifier;
use App\Support\H;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class QuizController extends Controller
{
    public function index(Request $request): View
    {
        $quizzes = $request->user()->quizzes()
            ->with(['schoolClass' => fn ($q) => $q->withCount('students')])
            ->withCount(['questions', 'attempts as submitted_count' => fn ($q) => $q->where('status', 'submitted')->select(DB::raw('count(distinct student_id)'))])
            ->latest()->latest('id')->get();
        $group = fn (Quiz $quiz): string => $quiz->state()['key'] === 'late' ? 'live' : $quiz->state()['key'];
        $counts = ['all' => $quizzes->count(), 'live' => 0, 'upcoming' => 0, 'draft' => 0, 'ended' => 0, 'closed' => 0];
        foreach ($quizzes as $quiz) {
            $counts[$group($quiz)]++;
        }
        $filter = array_key_exists((string) $request->query('status'), $counts) ? $request->query('status') : 'all';

        return view('teacher.quizzes.index', [
            'quizzes' => $filter === 'all' ? $quizzes : $quizzes->filter(fn (Quiz $q): bool => $group($q) === $filter),
            'filter' => $filter,
            'counts' => $counts,
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $classes = $request->user()->taughtClasses()->orderBy('name')->get();
        if ($classes->isEmpty()) {
            return redirect()->route('teacher.classes')->with('info', 'Create a class first — quizzes belong to a class.');
        }

        return view('teacher.quizzes.form', [
            'quiz' => new Quiz(['class_id' => (int) $request->query('class', $classes->first()->id)]),
            'classes' => $classes,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $quiz = $request->user()->quizzes()->create([...$this->validated($request), 'status' => 'draft']);

        return redirect()->route('teacher.quizzes.questions', $quiz->id)->with('success', 'Quiz created. Now add some questions.');
    }

    public function edit(Request $request, int $quiz): View
    {
        return view('teacher.quizzes.form', [
            'quiz' => $this->own($request, $quiz),
            'classes' => $request->user()->taughtClasses()->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, int $quiz): RedirectResponse
    {
        $quiz = $this->own($request, $quiz);
        $quiz->fill($this->validated($request));

        // Re-arm reminders when the schedule moves.
        if ($quiz->isDirty('start_time')) {
            $quiz->fill(['reminder_60_sent' => false, 'reminder_10_sent' => false]);
            if ($quiz->start_time?->isFuture()) {
                $quiz->live_notified = false;
            }
        }
        if ($quiz->isDirty(['end_time', 'time_limit_minutes'])) {
            $quiz->fill(['deadline_reminder_sent' => false, 'results_notified' => false]);
        }
        $quiz->save();

        return redirect()->route('teacher.quizzes.questions', $quiz->id)->with('success', 'Quiz settings saved.');
    }

    public function status(Request $request, Notifier $notifier, int $quiz): RedirectResponse
    {
        $quiz = $this->own($request, $quiz);
        $action = $request->validate(['action' => ['required', Rule::in(['publish', 'close', 'reopen', 'draft'])]])['action'];
        $back = (string) $request->input('back');
        $response = redirect(str_starts_with($back, '/teacher/') ? $back : route('teacher.quizzes.questions', $quiz->id));

        if ($action === 'close') {
            $quiz->update(['status' => 'closed']);

            return $response->with('success', 'Quiz closed. No new attempts can be started.');
        }
        if ($action === 'reopen') {
            $quiz->update(['status' => 'published']);

            return $response->with('success', 'Quiz reopened.');
        }
        if ($action === 'draft') {
            $quiz->update(['status' => 'draft']);

            return $response->with('success', 'Quiz moved back to drafts (hidden from students).');
        }

        if (! $quiz->questions()->exists()) {
            return $response->with('error', 'Add at least one question before publishing.');
        }
        $wasDraft = $quiz->status === 'draft';
        $isFuture = (bool) $quiz->start_time?->isFuture();
        $quiz->update(['status' => 'published', 'live_notified' => ! $isFuture]);
        if ($wasDraft) {
            $class = $quiz->schoolClass;
            $due = $quiz->end_time ? ' · '.($quiz->time_limit_minutes ? 'start by ' : 'due ').H::date($quiz->end_time) : '';
            $notifier->send(
                $class->students()->pluck('users.id'),
                $isFuture ? "New quiz: \"{$quiz->title}\"" : "New quiz live: \"{$quiz->title}\"",
                'quiz',
                $class->name.($isFuture ? ' · opens '.H::date($quiz->start_time) : '').$due,
                route('student.quizzes.show', $quiz->id, false),
                email: true,
            );
        }

        return $response->with('success', $isFuture
            ? 'Published! It opens '.H::date($quiz->start_time).' and students have been notified.'
            : 'Published! Students have been notified.');
    }

    public function publishResults(Request $request, Notifier $notifier, int $quiz): RedirectResponse
    {
        $quiz = $this->own($request, $quiz);
        $quiz->update(['results_published' => true, 'results_notified' => true]);
        $notifier->send(
            $quiz->attempts()->where('status', 'submitted')->distinct()->pluck('student_id'),
            "Results are out: \"{$quiz->title}\"",
            'result',
            'Tap to see your score and the correct answers.',
            route('student.results', absolute: false),
            email: true,
        );

        return redirect()->route('teacher.quizzes.results', $quiz->id)->with('success', 'Results released to students.');
    }

    public function duplicate(Request $request, int $quiz): RedirectResponse
    {
        $quiz = $this->own($request, $quiz);
        $copy = DB::transaction(function () use ($quiz): Quiz {
            $copy = Quiz::query()->create([
                ...$quiz->only([
                    'class_id', 'teacher_id', 'description', 'time_limit_minutes', 'allow_late', 'shuffle_questions',
                    'shuffle_options', 'max_attempts', 'negative_marking', 'pass_percent', 'show_results',
                ]),
                'title' => mb_substr("{$quiz->title} (copy)", 0, 150),
                'status' => 'draft',
            ]);
            foreach ($quiz->questions()->with('options')->get() as $question) {
                $new = $copy->questions()->create($question->only(['type', 'question_text', 'points', 'order_index', 'model_answer', 'explanation']));
                foreach ($question->options as $option) {
                    $new->options()->create($option->only(['option_text', 'is_correct', 'order_index']));
                }
            }

            return $copy;
        });

        return redirect()->route('teacher.quizzes.edit', $copy->id)->with('success', 'Quiz duplicated as a draft — set new dates and publish.');
    }

    public function destroy(Request $request, int $quiz): RedirectResponse
    {
        $quiz = $this->own($request, $quiz);
        $quiz->delete();

        return redirect()->route('teacher.quizzes')->with('success', "Deleted \"{$quiz->title}\".");
    }

    private function own(Request $request, int $id): Quiz
    {
        return $request->user()->quizzes()->findOrFail($id);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'class_id' => ['required', Rule::exists('classes', 'id')->where('teacher_id', $request->user()->id)],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:3000'],
            'time_limit_minutes' => ['nullable', 'integer', 'min:0', 'max:600'],
            'start_time' => ['nullable', 'date'],
            'end_time' => ['nullable', 'date', ...($request->filled('start_time') ? ['after:start_time'] : [])],
            'max_attempts' => ['required', 'integer', 'min:0', 'max:50'],
            'negative_marking' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'pass_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'show_results' => ['required', Rule::in(['immediately', 'after_deadline', 'manual'])],
        ], [
            'class_id.exists' => 'Pick one of your classes.',
            'end_time.after' => 'The deadline must be after the start time.',
            'time_limit_minutes.max' => 'Time limit can be at most 600 minutes.',
        ]);

        return [
            ...$data,
            'description' => $data['description'] ?? null,
            'time_limit_minutes' => ((int) ($data['time_limit_minutes'] ?? 0)) ?: null,
            'start_time' => $data['start_time'] ?? null,
            'end_time' => $data['end_time'] ?? null,
            'negative_marking' => (float) ($data['negative_marking'] ?? 0),
            'pass_percent' => (int) ($data['pass_percent'] ?? 40),
            'allow_late' => $request->boolean('allow_late'),
            'shuffle_questions' => $request->boolean('shuffle_questions'),
            'shuffle_options' => $request->boolean('shuffle_options'),
        ];
    }
}
