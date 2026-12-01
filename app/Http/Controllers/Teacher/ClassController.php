<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\Notifier;
use App\Support\H;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ClassController extends Controller
{
    public function index(Request $request): View
    {
        return view('teacher.classes.index', [
            'classes' => $request->user()->taughtClasses()->withCount(['students', 'quizzes'])->latest()->latest('id')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $class = $request->user()->taughtClasses()->create([...$this->validated($request), 'join_code' => $this->uniqueJoinCode()]);

        return redirect()->route('teacher.classes.show', $class->id)
            ->with('success', "Class \"{$class->name}\" created. Share the join code with your students!");
    }

    public function show(Request $request, int $class): View
    {
        $class = $this->own($request, $class);
        $progress = Attempt::query()
            ->where('status', 'submitted')
            ->whereRelation('quiz', 'class_id', $class->id)
            ->get()
            ->groupBy('student_id')
            ->map(function ($attempts): array {
                $graded = $attempts->where('needs_grading', false)->where('max_score', '>', 0);

                return [
                    'done' => $attempts->unique('quiz_id')->count(),
                    'avg' => $graded->isEmpty() ? null : (int) round($graded->avg(fn (Attempt $a): float => $a->score / $a->max_score * 100)),
                ];
            });

        return view('teacher.classes.show', [
            'class' => $class,
            'members' => $class->students()->orderBy('name')->get(),
            'progress' => $progress,
            'quizzes' => $class->quizzes()->withCount(['attempts as submitted_count' => fn ($q) => $q->where('status', 'submitted')->select(\DB::raw('count(distinct student_id)'))])->latest()->latest('id')->get(),
            'announcements' => $class->announcements()->latest()->latest('id')->limit(20)->get(),
        ]);
    }

    public function update(Request $request, int $class): RedirectResponse
    {
        $class = $this->own($request, $class);
        $class->update($this->validated($request));

        return redirect()->route('teacher.classes.show', $class->id)->with('success', 'Class updated.');
    }

    public function regenerateCode(Request $request, int $class): RedirectResponse
    {
        $class = $this->own($request, $class);
        $class->update(['join_code' => $this->uniqueJoinCode()]);

        return redirect()->route('teacher.classes.show', $class->id)->with('success', 'New join code generated. The old one no longer works.');
    }

    public function addMembers(Request $request, Notifier $notifier, int $class): RedirectResponse
    {
        $class = $this->own($request, $class);
        $emails = collect(preg_split('/[\s,;]+/', (string) $request->input('emails'), -1, PREG_SPLIT_NO_EMPTY) ?: [])
            ->map(fn (string $e): string => mb_strtolower($e))->unique()->take(200);
        $students = User::query()->where('role', User::ROLE_STUDENT)->whereIn('email', $emails)->get();
        $added = $class->students()->syncWithoutDetaching($students->pluck('id')->all())['attached'];
        $notifier->send($added, "You were added to \"{$class->name}\"", 'class', "By {$request->user()->name}", route('student.classes.show', $class->id, false));

        $missing = $emails->diff($students->pluck('email'));
        $response = redirect()->to(route('teacher.classes.show', $class->id).'#members');
        if ($added) {
            $response->with('success', 'Added '.count($added).' '.Str::plural('student', count($added)).'.');
        }
        if ($missing->isNotEmpty()) {
            $response->with('error', 'No student account for: '.$missing->take(5)->implode(', ').($missing->count() > 5 ? '…' : ''));
        }
        if (! $added && $missing->isEmpty()) {
            $response->with('info', 'Those students are already in the class.');
        }

        return $response;
    }

    public function removeMember(Request $request, int $class, int $student): RedirectResponse
    {
        $class = $this->own($request, $class);
        $class->students()->detach($student);

        return redirect()->to(route('teacher.classes.show', $class->id).'#members')->with('success', 'Student removed from the class.');
    }

    public function announce(Request $request, Notifier $notifier, int $class): RedirectResponse
    {
        $class = $this->own($request, $class);
        $data = $request->validate(['title' => ['required', 'string', 'max:200'], 'body' => ['nullable', 'string', 'max:3000']]);
        $class->announcements()->create([...$data, 'teacher_id' => $request->user()->id]);
        $notifier->send(
            $class->students()->pluck('users.id'),
            "{$class->name}: {$data['title']}",
            'announcement',
            mb_substr((string) ($data['body'] ?? ''), 0, 200),
            route('student.classes.show', $class->id, false),
            email: true,
        );

        return redirect()->route('teacher.classes.show', $class->id)->with('success', 'Announcement posted and students notified.');
    }

    public function destroyAnnouncement(Request $request, int $class, int $announcement): RedirectResponse
    {
        $class = $this->own($request, $class);
        $class->announcements()->whereKey($announcement)->delete();

        return redirect()->route('teacher.classes.show', $class->id);
    }

    public function destroy(Request $request, int $class): RedirectResponse
    {
        $class = $this->own($request, $class);
        $class->delete();

        return redirect()->route('teacher.classes')->with('success', "Class \"{$class->name}\" deleted, with its quizzes and results.");
    }

    private function own(Request $request, int $id): SchoolClass
    {
        return $request->user()->taughtClasses()->findOrFail($id);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'subject' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'color' => ['required', Rule::in(H::CLASS_COLORS)],
        ]);
    }

    private function uniqueJoinCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (SchoolClass::query()->where('join_code', $code)->exists());

        return $code;
    }
}
