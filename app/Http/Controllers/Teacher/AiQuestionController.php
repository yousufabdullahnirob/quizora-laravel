<?php

namespace App\Http\Controllers\Teacher;

use App\Exceptions\Ai\GenerationFailed;
use App\Http\Controllers\Controller;
use App\Jobs\GenerateQuestionSuggestions;
use App\Models\Question;
use App\Models\QuestionSuggestion;
use App\Models\Quiz;
use App\Services\Ai\Questions\GenerationRequest;
use App\Services\Ai\Questions\GenerationStatus;
use App\Services\Ai\Questions\PptxReader;
use App\Services\Ai\Questions\QuestionGenerator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * The AI question helper: a teacher gives slides or a topic, reviews the suggestions and keeps the good ones.
 */
class AiQuestionController extends Controller
{
    public function __construct(public GenerationStatus $status) {}

    public function index(Request $request, QuestionGenerator $generator, int $quiz): View
    {
        $quiz = $this->ownQuiz($request, $quiz);
        $outcome = $this->status->pullOutcome($quiz->id);
        if (isset($outcome['added'])) {
            session()->now('success', $outcome['added'].' '.Str::plural('suggestion', $outcome['added']).' ready. Keep the ones you want.');
        }

        return view('teacher.quizzes.ai', [
            'quiz' => $quiz,
            'suggestions' => $quiz->suggestions()->get(),
            'questionCount' => $quiz->questions()->count(),
            'isSample' => $generator->isSample(),
            'runningSince' => $this->status->runningSince($quiz->id),
            'failure' => $outcome['error'] ?? null,
            'maxUploadKb' => $this->maxUploadKb(),
        ]);
    }

    public function status(Request $request, int $quiz): JsonResponse
    {
        $quiz = $this->ownQuiz($request, $quiz);

        return response()->json(['running' => $this->status->runningSince($quiz->id) !== null]);
    }

    public function generate(Request $request, PptxReader $reader, int $quiz): RedirectResponse
    {
        $quiz = $this->ownQuiz($request, $quiz);
        $maxKb = $this->maxUploadKb();
        $data = $request->validate([
            'slides' => ['nullable', 'file', 'extensions:pptx', "max:{$maxKb}"],
            'topic' => ['nullable', 'required_without:slides', 'string', 'max:2000'],
            'count' => ['required', 'integer', 'min:1', 'max:'.config('quizora.ai.max_questions')],
            'types' => ['required', 'array', 'min:1'],
            'types.*' => [Rule::in(array_keys(Question::TYPES))],
            'points' => ['required', 'numeric', 'min:0.25', 'max:100'],
        ], [
            'slides.uploaded' => 'The file did not upload. It must be under '.round($maxKb / 1024, 1).' MB.',
            'slides.max' => 'The file must be under '.round($maxKb / 1024, 1).' MB.',
            'slides.extensions' => 'Upload a PowerPoint file ending in .pptx (the older .ppt format is not supported).',
            'topic.required_without' => 'Upload a PowerPoint file or type a topic.',
            'types.required' => 'Pick at least one question type.',
        ]);

        $room = config('quizora.ai.max_pending') - $quiz->suggestions()->count();
        if ($room < 1) {
            return $this->back($quiz->id, 'suggestions')->with('error', 'Review the waiting suggestions first, then ask for more.');
        }

        $file = $request->file('slides');
        $topic = trim((string) ($data['topic'] ?? ''));
        try {
            $material = $file instanceof UploadedFile ? $reader->text($file->getRealPath()) : '';
        } catch (GenerationFailed $e) {
            return $this->back($quiz->id)->withInput()->withErrors(['slides' => $e->getMessage()]);
        }

        if (! $this->status->start($quiz->id)) {
            return $this->back($quiz->id)->with('error', 'Questions are already being written for this quiz. They will appear here shortly.');
        }

        $limit = config('quizora.ai.max_material_chars');
        GenerateQuestionSuggestions::dispatch(
            $quiz->id,
            new GenerationRequest($topic, mb_substr($material, 0, $limit), min((int) $data['count'], $room), array_values($data['types'])),
            (float) $data['points'],
            implode(' · ', array_filter([$file?->getClientOriginalName(), $topic === '' ? null : 'Topic: '.Str::limit($topic, 80)])),
        );

        $response = $this->back($quiz->id, 'suggestions');

        return mb_strlen($material) > $limit ? $response->with('info', 'The slides are very long, so only the first part is used.') : $response;
    }

    public function accept(Request $request, int $suggestion): RedirectResponse
    {
        $suggestion = $this->ownSuggestion($request, $suggestion);
        $next = $this->nextAnchor($suggestion);

        DB::transaction(function () use ($suggestion): void {
            // Claiming the row first means a double click cannot add the question twice.
            abort_unless(QuestionSuggestion::query()->whereKey($suggestion->id)->delete() === 1, 404);
            $suggestion->quiz->addQuestion(
                $suggestion->only(['type', 'question_text', 'points', 'model_answer', 'explanation']),
                $suggestion->options,
            );
        });

        return $this->back($suggestion->quiz_id, $next)->with('success', 'Added to the quiz.');
    }

    public function reject(Request $request, int $suggestion): RedirectResponse
    {
        $suggestion = $this->ownSuggestion($request, $suggestion);
        $next = $this->nextAnchor($suggestion);
        $suggestion->delete();

        return $this->back($suggestion->quiz_id, $next)->with('info', 'Suggestion removed.');
    }

    /**
     * The smaller of our own limit and what this PHP server accepts.
     */
    private function maxUploadKb(): int
    {
        return (int) min(config('quizora.ai.max_upload_kb'), intdiv((int) UploadedFile::getMaxFilesize(), 1024));
    }

    private function nextAnchor(QuestionSuggestion $suggestion): string
    {
        $next = $suggestion->quiz->suggestions()->where('id', '>', $suggestion->id)->value('id');

        return $next === null ? 'suggestions' : "s{$next}";
    }

    private function ownQuiz(Request $request, int $id): Quiz
    {
        return $request->user()->quizzes()->findOrFail($id);
    }

    private function ownSuggestion(Request $request, int $id): QuestionSuggestion
    {
        return QuestionSuggestion::query()->whereRelation('quiz', 'teacher_id', $request->user()->id)->findOrFail($id);
    }

    private function back(int $quizId, string $anchor = ''): RedirectResponse
    {
        return redirect()->to(route('teacher.quizzes.ai', $quizId).($anchor ? "#{$anchor}" : ''));
    }
}
