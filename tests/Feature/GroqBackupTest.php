<?php

namespace Tests\Feature;

use App\Exceptions\Ai\GenerationFailed;
use App\Services\Ai\Clients\AiClient;
use App\Services\Ai\Clients\FallbackAiClient;
use App\Services\Ai\Clients\GeminiClient;
use App\Services\Ai\Clients\GroqClient;
use App\Services\Ai\Questions\GenerationRequest;
use App\Services\Ai\Questions\QuestionGenerator;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GroqBackupTest extends TestCase
{
    public function test_groq_is_the_backup_only_when_its_key_is_set(): void
    {
        config(['quizora.ai.driver' => 'gemini', 'quizora.ai.keys' => ['g-key'], 'quizora.ai.groq_key' => '']);
        $this->assertInstanceOf(GeminiClient::class, app(AiClient::class));

        config(['quizora.ai.groq_key' => 'groq-key']);
        $this->assertInstanceOf(FallbackAiClient::class, app(AiClient::class));

        config(['quizora.ai.driver' => 'groq']);
        $this->assertInstanceOf(GroqClient::class, app(AiClient::class));
    }

    public function test_questions_come_from_groq_when_gemini_cannot_answer(): void
    {
        config(['quizora.ai.driver' => 'gemini', 'quizora.ai.keys' => ['g-key'], 'quizora.ai.model' => 'only-model', 'quizora.ai.groq_key' => 'groq-key', 'quizora.ai.groq_model' => 'groq-model']);
        $question = ['type' => 'mcq', 'question_text' => 'Q', 'options' => [['option_text' => 'A', 'is_correct' => true]], 'explanation' => 'E'];
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'high demand']], 503),
            'api.groq.com/*' => Http::response(['choices' => [['message' => ['content' => json_encode(['questions' => [$question]])], 'finish_reason' => 'stop']]]),
        ]);

        $result = app(QuestionGenerator::class)->generate(new GenerationRequest('Topic', '', 1, ['mcq']));

        $this->assertSame([$question], $result);
        Http::assertSent(function (Request $request): bool {
            if (! str_contains($request->url(), 'api.groq.com')) {
                return false;
            }
            $system = $request['messages'][0]['content'];

            return $request->hasHeader('Authorization', 'Bearer groq-key')
                && $request['model'] === 'groq-model'
                && $request['response_format'] === ['type' => 'json_object']
                && str_contains($system, '"type":"object"') && ! str_contains($system, 'OBJECT') && ! str_contains($system, 'propertyOrdering');
        });
    }

    public function test_groq_moves_to_the_next_model_and_explains_failures(): void
    {
        $answer = ['choices' => [['message' => ['content' => 'OK'], 'finish_reason' => 'stop']]];
        Http::fake([
            'api.groq.com/*' => Http::sequence()
                ->push(['error' => ['message' => 'decommissioned', 'code' => 'model_decommissioned']], 400)
                ->push(['error' => ['message' => 'rate limit']], 429)
                ->push($answer)
                ->push(['error' => ['message' => 'Invalid API Key']], 401)
                ->push(['choices' => [['message' => ['content' => 'half'], 'finish_reason' => 'length']]]),
        ]);

        $this->assertSame('OK', (new GroqClient('k', 'old, busy, good'))->generate('system', 'prompt'));
        $models = collect(Http::recorded())->map(fn (array $pair): string => $pair[0]['model'])->all();
        $this->assertSame(['old', 'busy', 'good'], $models);

        foreach (['did not accept its key' => 'a, b', 'cut off' => 'a'] as $expected => $models) {
            try {
                (new GroqClient('k', $models))->generate('system', 'prompt');
                $this->fail("No failure for: {$expected}");
            } catch (GenerationFailed $e) {
                $this->assertStringContainsString($expected, $e->getMessage());
            }
        }
        Http::assertSentCount(5);
    }

    public function test_when_both_fail_the_teacher_hears_geminis_reason(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'Quota exceeded']], 429),
            'api.groq.com/*' => Http::response([], 503),
        ]);
        $client = new FallbackAiClient([new GeminiClient('g', 'm'), new GroqClient('k', 'x')]);

        $this->expectExceptionMessage('usage limit');
        $client->generate('system', 'prompt');
    }

    public function test_without_a_key_groq_is_not_called(): void
    {
        Http::fake();

        try {
            (new GroqClient(null))->generate('system', 'prompt');
            $this->fail('No failure');
        } catch (GenerationFailed $e) {
            $this->assertStringContainsString('not set up yet', $e->getMessage());
        }
        Http::assertNothingSent();
    }
}
