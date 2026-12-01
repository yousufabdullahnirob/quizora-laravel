<?php

namespace Tests\Feature;

use App\Exceptions\Ai\GenerationFailed;
use App\Services\Ai\Clients\GeminiClient;
use App\Services\Ai\Questions\AiQuestionGenerator;
use App\Services\Ai\Questions\GenerationRequest;
use App\Services\Ai\Questions\QuestionGenerator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeminiClientTest extends TestCase
{
    public function test_the_gemini_driver_is_chosen_from_config(): void
    {
        config(['quizora.ai.driver' => 'gemini', 'quizora.ai.keys' => ['test-key', null], 'quizora.ai.model' => null]);

        $generator = app(QuestionGenerator::class);

        $this->assertInstanceOf(AiQuestionGenerator::class, $generator);
        $this->assertFalse($generator->isSample());
    }

    public function test_questions_are_read_from_the_structured_answer(): void
    {
        $questions = [
            ['type' => 'mcq', 'question_text' => 'What is 2 + 2?', 'options' => [['option_text' => '4', 'is_correct' => true], ['option_text' => '5', 'is_correct' => false]], 'explanation' => 'Basic sum.'],
            ['type' => 'short', 'question_text' => 'Name the force that pulls things down.', 'model_answer' => 'Gravity', 'explanation' => 'Gravity.'],
        ];
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->answer(json_encode(['questions' => $questions])))]);

        $result = $this->generator('test-key', 'gemini-test')->generate(new GenerationRequest('Arithmetic', "Slide 1:\nSums", 2, ['mcq', 'short']));

        $this->assertSame($questions, $result);
        Http::assertSent(function (Request $request): bool {
            $prompt = $request['contents'][0]['parts'][0]['text'];

            return $request->url() === 'https://generativelanguage.googleapis.com/v1beta/models/gemini-test:generateContent'
                && $request->hasHeader('x-goog-api-key', 'test-key')
                && ! str_contains($request->url(), 'test-key')
                && str_contains($prompt, 'exactly 2 quiz questions') && str_contains($prompt, 'Arithmetic') && str_contains($prompt, 'Sums')
                && ! str_contains($prompt, '"truefalse"')
                && $request['generationConfig']['responseSchema']['properties']['questions']['items']['properties']['type']['enum'] === ['mcq', 'short'];
        });
    }

    public function test_failures_are_explained_in_words_a_teacher_understands(): void
    {
        $request = new GenerationRequest('Topic', '', 3, ['mcq']);
        $cases = [
            'usage limit' => Http::response(['error' => ['message' => 'Quota exceeded']], 429),
            'did not accept its key' => Http::response(['error' => ['message' => 'API key not valid.']], 400),
            'was not found' => Http::response(['error' => ['message' => 'model not found']], 404),
            'having trouble' => Http::response([], 503),
            'refused this request' => Http::response(['promptFeedback' => ['blockReason' => 'SAFETY']]),
            'cut off' => Http::response($this->answer('{"questions": [', 'MAX_TOKENS')),
            'could not read' => Http::response($this->answer('not json')),
        ];

        Http::fake(['*' => Http::sequence(array_values($cases))]);

        foreach (array_keys($cases) as $expected) {
            try {
                $this->generator('test-key', 'only-model')->generate($request);
                $this->fail("No failure for: {$expected}");
            } catch (GenerationFailed $e) {
                $this->assertStringContainsString($expected, $e->getMessage());
            }
        }
    }

    public function test_a_missing_key_fails_without_calling_the_service(): void
    {
        Http::fake();

        $this->expectException(GenerationFailed::class);
        $this->expectExceptionMessage('not set up yet');

        try {
            $this->generator('')->generate(new GenerationRequest('Topic', '', 1, ['mcq']));
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_the_second_key_is_tried_only_when_the_first_cannot_be_used(): void
    {
        $request = new GenerationRequest('Topic', '', 1, ['mcq']);
        $client = fn (): AiQuestionGenerator => new AiQuestionGenerator(new GeminiClient(['key-one', '', 'key-two'], 'only-model'));
        $answer = $this->answer(json_encode(['questions' => [['type' => 'mcq', 'question_text' => 'Q', 'explanation' => 'E']]]));

        $quota = ['error' => ['message' => 'Quota exceeded']];
        Http::fake(['*' => Http::sequence()->push($quota, 429)->push($answer)->push([], 503)->push($quota, 429)->push($quota, 429)]);

        $this->assertCount(1, $client()->generate($request));
        $keys = collect(Http::recorded())->map(fn (array $pair): string => $pair[0]->header('x-goog-api-key')[0])->all();
        $this->assertSame(['key-one', 'key-two'], $keys);

        // A problem that is not about the key is not retried with another key.
        try {
            $client()->generate($request);
            $this->fail('No failure');
        } catch (GenerationFailed $e) {
            $this->assertStringContainsString('having trouble', $e->getMessage());
        }
        Http::assertSentCount(3);

        // When every key is out of quota, the teacher hears about the quota.
        $this->expectExceptionMessage('usage limit');
        $client()->generate($request);
    }

    public function test_a_busy_or_missing_model_hands_over_to_the_next_one(): void
    {
        $request = new GenerationRequest('Topic', '', 1, ['mcq']);
        $answer = $this->answer(json_encode(['questions' => [['type' => 'mcq', 'question_text' => 'Q', 'explanation' => 'E']]]));
        $quota = ['error' => ['message' => 'Quota exceeded']];
        Http::fake([
            '*/models/busy:*' => Http::response(['error' => ['message' => 'high demand']], 503),
            '*/models/gone:*' => Http::response(['error' => ['message' => 'not found']], 404),
            '*/models/slow:*' => fn () => throw new ConnectionException('timed out'),
            '*/models/spent:*' => Http::response($quota, 429),
            '*/models/bad-request:*' => Http::response(['error' => ['message' => 'Invalid JSON payload']], 400),
            '*/models/works:*' => Http::response($answer),
        ]);
        $models = fn (): array => collect(Http::recorded())->map(fn (array $pair): string => explode(':', explode('/models/', $pair[0]->url())[1])[0].'/'.$pair[0]->header('x-goog-api-key')[0])->all();

        $client = new AiQuestionGenerator(new GeminiClient(['k1', 'k2'], 'busy, gone,slow,spent,works,bad-request'));
        $this->assertCount(1, $client->generate($request));
        // "slow" was tried too, but a request that never got an answer is not in the fake's record.
        $this->assertSame(['busy/k1', 'gone/k1', 'spent/k1', 'spent/k2', 'works/k1'], $models());

        // A mistake in the request itself is not retried anywhere else.
        $this->expectExceptionMessage('could not handle this request');
        (new AiQuestionGenerator(new GeminiClient(['k1', 'k2'], ['bad-request', 'works'])))->generate($request);
    }

    public function test_the_default_models_are_used_when_none_is_set(): void
    {
        Http::fake(['*' => Http::response($this->answer(json_encode(['questions' => []])))]);

        $this->generator('test-key')->generate(new GenerationRequest('Topic', '', 1, ['mcq']));

        Http::assertSent(fn ($request): bool => str_contains($request->url(), '/models/'.GeminiClient::DEFAULT_MODELS[0].':generateContent'));
    }

    private function generator(string $key, ?string $model = null): AiQuestionGenerator
    {
        return new AiQuestionGenerator(new GeminiClient($key, $model));
    }

    /**
     * @return array<string, mixed>
     */
    private function answer(string $text, string $finishReason = 'STOP'): array
    {
        return ['candidates' => [['content' => ['parts' => [['text' => $text]]], 'finishReason' => $finishReason]]];
    }
}
