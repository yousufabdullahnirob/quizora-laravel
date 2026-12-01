<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Question;
use App\Models\Quiz;
use App\Services\GradingService;
use App\Services\QuestionImporter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class QuestionController extends Controller
{
    public function __construct(public GradingService $grading) {}

    public function index(Request $request, int $quiz): View
    {
        $quiz = $this->ownQuiz($request, $quiz);

        return view('teacher.quizzes.questions', [
            'quiz' => $quiz,
            'questions' => $quiz->questions()->with('options')->get(),
            'hasAttempts' => $quiz->attempts()->exists(),
        ]);
    }

    public function store(Request $request, int $quiz): RedirectResponse
    {
        $quiz = $this->ownQuiz($request, $quiz);
        [$data, $options] = $this->parse($request);
        $question = $quiz->addQuestion($data, $options);

        return $this->back($quiz->id, "q{$question->id}")->with('success', 'Question added');
    }

    public function update(Request $request, int $question): RedirectResponse
    {
        $question = $this->ownQuestion($request, $question);
        [$data, $options] = $this->parse($request);
        DB::transaction(function () use ($question, $data, $options): void {
            $question->update($data);
            // Options are updated in place so their ids stay stable and saved answers still match.
            $old = $question->options()->get()->values();
            foreach ($options as $i => $option) {
                $old->has($i)
                    ? $old[$i]->update([...$option, 'order_index' => $i])
                    : $question->options()->create([...$option, 'order_index' => $i]);
            }
            $old->slice(count($options))->each->delete();
            $this->grading->regradeQuestion($question);
        });

        return $this->back($question->quiz_id, "q{$question->id}")->with('success', 'Question updated (and existing submissions re-graded).');
    }

    public function destroy(Request $request, int $question): RedirectResponse
    {
        $question = $this->ownQuestion($request, $question);
        $quiz = $question->quiz;
        $question->delete();
        $this->grading->recalculateQuiz($quiz);

        return $this->back($quiz->id)->with('success', 'Question deleted.');
    }

    public function move(Request $request, int $question): RedirectResponse
    {
        $question = $this->ownQuestion($request, $question);
        $ids = $question->quiz->questions()->pluck('id')->all();
        $from = array_search($question->id, $ids, true);
        $to = $request->input('dir') === 'up' ? $from - 1 : $from + 1;
        if (isset($ids[$to])) {
            [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
        }
        foreach ($ids as $position => $id) {
            Question::query()->whereKey($id)->update(['order_index' => $position + 1]);
        }

        return $this->back($question->quiz_id, "q{$question->id}");
    }

    public function import(Request $request, QuestionImporter $importer, int $quiz): RedirectResponse
    {
        $quiz = $this->ownQuiz($request, $quiz);
        $data = $request->validate(['text' => ['nullable', 'string', 'max:100000'], 'points' => ['nullable', 'numeric', 'min:0.25', 'max:100']]);
        $result = DB::transaction(fn (): array => $importer->import($quiz, (string) ($data['text'] ?? ''), (float) ($data['points'] ?? 1)));

        $response = $this->back($quiz->id);
        if ($result['added']) {
            $response->with('success', "Imported {$result['added']} ".Str::plural('question', $result['added']));
        }
        if ($result['skipped']) {
            $response->with('error', 'Skipped question block(s) #'.implode(', #', $result['skipped']).' — check the options and the * for the correct answer.');
        }
        if (! $result['added'] && ! $result['skipped']) {
            $response->with('error', 'Nothing to import.');
        }

        return $response;
    }

    private function ownQuiz(Request $request, int $id): Quiz
    {
        return $request->user()->quizzes()->findOrFail($id);
    }

    private function ownQuestion(Request $request, int $id): Question
    {
        return Question::query()->whereRelation('quiz', 'teacher_id', $request->user()->id)->findOrFail($id);
    }

    private function back(int $quizId, string $anchor = ''): RedirectResponse
    {
        return redirect()->to(route('teacher.quizzes.questions', $quizId).($anchor ? "#{$anchor}" : ''));
    }

    /**
     * Turns the question form into question attributes and its options.
     *
     * @return array{0: array<string, mixed>, 1: list<array{option_text: string, is_correct: bool}>}
     */
    private function parse(Request $request): array
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Question::TYPES))],
            'question_text' => ['required', 'string', 'max:5000'],
            'points' => ['required', 'numeric', 'min:0.25', 'max:100'],
            'model_answer' => ['nullable', 'string', 'max:1000'],
            'explanation' => ['nullable', 'string', 'max:2000'],
            'options' => ['array', 'max:8'],
            'options.*' => ['nullable', 'string', 'max:500'],
            'correct' => ['array'],
            'tf_answer' => ['nullable', Rule::in(['true', 'false'])],
        ], ['question_text.required' => 'Question text is required.']);
        $type = $data['type'];
        $options = [];

        if ($type === 'truefalse') {
            $isTrue = ($data['tf_answer'] ?? 'true') === 'true';
            $options = [['option_text' => 'True', 'is_correct' => $isTrue], ['option_text' => 'False', 'is_correct' => ! $isTrue]];
        } elseif ($type !== 'short') {
            $correct = array_map('strval', $data['correct'] ?? []);
            foreach ($data['options'] ?? [] as $i => $text) {
                if (trim((string) $text) !== '') {
                    $options[] = ['option_text' => trim($text), 'is_correct' => in_array((string) $i, $correct, true)];
                }
            }
            $marked = count(array_filter($options, fn (array $o): bool => $o['is_correct']));
            $error = match (true) {
                count($options) < 2 => 'Add at least two options.',
                $marked === 0 => 'Mark the correct answer.',
                $type === 'mcq' && $marked > 1 => 'Multiple choice can have only one correct answer — use "Multiple answers" instead.',
                default => null,
            };
            if ($error) {
                throw ValidationException::withMessages(['options' => $error]);
            }
        }

        return [[
            'type' => $type,
            'question_text' => $data['question_text'],
            'points' => (float) $data['points'],
            'model_answer' => $type === 'short' ? ($data['model_answer'] ?? null) : null,
            'explanation' => $data['explanation'] ?? null,
        ], $options];
    }
}
