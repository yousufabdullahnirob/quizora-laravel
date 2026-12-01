<?php

namespace App\Providers;

use App\Models\Attempt;
use App\Services\Ai\Clients\AiClient;
use App\Services\Ai\Clients\FallbackAiClient;
use App\Services\Ai\Clients\GeminiClient;
use App\Services\Ai\Clients\GroqClient;
use App\Services\Ai\Questions\AiQuestionGenerator;
use App\Services\Ai\Questions\QuestionGenerator;
use App\Services\Ai\Questions\SampleQuestionGenerator;
use App\Services\Ai\Results\AiResultsAnalyst;
use App\Services\Ai\Results\ResultsAnalyst;
use App\Services\Ai\Results\SampleResultsAnalyst;
use App\Support\H;
use Illuminate\Foundation\AliasLoader;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        AliasLoader::getInstance()->alias('H', H::class);

        // QUIZORA_AI_DRIVER picks the AI service for both the question helper and questions about results.
        // With the gemini driver, Groq is tried as a backup whenever QUIZORA_GROQ_KEY is set.
        $this->app->bind(AiClient::class, function (): AiClient {
            $groq = fn (int $budget): GroqClient => new GroqClient(config('quizora.ai.groq_key'), config('quizora.ai.groq_model'), $budget);
            if ($this->aiDriver() === 'groq') {
                return $groq(200);
            }
            $backup = $groq(60);
            if (! $backup->hasKey()) {
                return new GeminiClient(config('quizora.ai.keys'), config('quizora.ai.model'));
            }

            // Together these stay inside the queued job's 240 seconds.
            return new FallbackAiClient([new GeminiClient(config('quizora.ai.keys'), config('quizora.ai.model'), 150), $backup]);
        });
        $this->app->bind(QuestionGenerator::class, fn (): QuestionGenerator => $this->aiDriver() === 'sample'
            ? new SampleQuestionGenerator
            : $this->app->make(AiQuestionGenerator::class));
        $this->app->bind(ResultsAnalyst::class, fn (): ResultsAnalyst => $this->aiDriver() === 'sample'
            ? new SampleResultsAnalyst
            : $this->app->make(AiResultsAnalyst::class));
    }

    private function aiDriver(): string
    {
        $driver = (string) config('quizora.ai.driver');
        if (! in_array($driver, ['sample', 'gemini', 'groq'], true)) {
            throw new InvalidArgumentException("Unknown QUIZORA_AI_DRIVER: {$driver}");
        }

        return $driver;
    }

    public function boot(): void
    {
        View::composer('layouts.app', function ($view): void {
            $user = auth()->user();
            $view->with([
                'currentUser' => $user,
                'unreadCount' => $user->inbox()->where('is_read', false)->count(),
                'pendingGrading' => $user->isTeacher()
                    ? Attempt::query()->where('status', 'submitted')->where('needs_grading', true)
                        ->whereRelation('quiz', 'teacher_id', $user->id)->count()
                    : 0,
            ]);
        });
    }
}
