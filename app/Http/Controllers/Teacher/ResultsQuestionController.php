<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Jobs\AnswerResultsQuestion;
use App\Models\Quiz;
use App\Services\Ai\Results\ResultsConversation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "Ask about these results": the teacher asks in their own words and gets an answer from the quiz's results.
 */
class ResultsQuestionController extends Controller
{
    public function __construct(public ResultsConversation $conversation) {}

    public function ask(Request $request, int $quiz): RedirectResponse
    {
        $quiz = $this->ownQuiz($request, $quiz);
        $data = $request->validate(
            ['question' => ['required', 'string', 'max:500']],
            ['question.required' => 'Type a question first.'],
        );

        if (! $this->conversation->ask($quiz->id, trim($data['question']))) {
            return $this->back($quiz)->with('error', 'Your last question is still being answered. Ask the next one when it arrives.');
        }
        AnswerResultsQuestion::dispatch($quiz->id, trim($data['question']));

        return $this->back($quiz);
    }

    public function status(Request $request, int $quiz): JsonResponse
    {
        $quiz = $this->ownQuiz($request, $quiz);

        return response()->json(['running' => $this->conversation->runningSince($quiz->id) !== null]);
    }

    public function clear(Request $request, int $quiz): RedirectResponse
    {
        $quiz = $this->ownQuiz($request, $quiz);
        if ($this->conversation->runningSince($quiz->id) !== null) {
            return $this->back($quiz)->with('error', 'Wait for the answer, then clear the conversation.');
        }
        $this->conversation->clear($quiz->id);

        return $this->back($quiz)->with('info', 'Conversation cleared.');
    }

    private function ownQuiz(Request $request, int $id): Quiz
    {
        return $request->user()->quizzes()->findOrFail($id);
    }

    private function back(Quiz $quiz): RedirectResponse
    {
        return redirect()->to(route('teacher.quizzes.results', ['quiz' => $quiz->id, 'tab' => 'ask']).'#ask');
    }
}
