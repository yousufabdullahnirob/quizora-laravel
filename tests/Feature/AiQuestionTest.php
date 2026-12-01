<?php

namespace Tests\Feature;

use App\Exceptions\Ai\GenerationFailed;
use App\Jobs\GenerateQuestionSuggestions;
use App\Models\QuestionSuggestion;
use App\Models\Quiz;
use App\Models\User;
use App\Services\Ai\Questions\GenerationRequest;
use App\Services\Ai\Questions\GenerationStatus;
use App\Services\Ai\Questions\QuestionGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;
use ZipArchive;

class AiQuestionTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_topic_produces_suggestions_without_touching_the_quiz(): void
    {
        $quiz = Quiz::factory()->create();
        $this->actingAs($quiz->teacher);

        $this->post("/teacher/quizzes/{$quiz->id}/ai", $this->ask(['topic' => 'Newton laws', 'count' => 4, 'types' => ['mcq', 'multi', 'truefalse', 'short'], 'points' => 2]))
            ->assertSessionHasNoErrors()->assertRedirect("/teacher/quizzes/{$quiz->id}/ai#suggestions");

        $this->assertSame(['mcq', 'multi', 'truefalse', 'short'], $quiz->suggestions()->pluck('type')->all());
        $this->assertSame(0, $quiz->questions()->count());
        $this->get("/teacher/quizzes/{$quiz->id}/ai")->assertOk()->assertSee('4 suggestions ready')->assertSee('Newton laws')
            ->assertSee('Add to quiz')->assertSee('No AI service is connected yet')->assertDontSee('Writing questions');
        $this->get("/teacher/quizzes/{$quiz->id}/ai")->assertDontSee('suggestions ready');
    }

    public function test_questions_are_written_in_the_background_one_request_at_a_time(): void
    {
        Queue::fake();
        $quiz = Quiz::factory()->create();
        $this->actingAs($quiz->teacher);

        $this->post("/teacher/quizzes/{$quiz->id}/ai", $this->ask(['topic' => 'Optics', 'count' => 3]))->assertSessionHasNoErrors();
        Queue::assertPushed(GenerateQuestionSuggestions::class, fn (GenerateQuestionSuggestions $job): bool => $job->quizId === $quiz->id
            && $job->request->topic === 'Optics' && $job->request->count === 3);
        $this->assertDatabaseCount('question_suggestions', 0);

        $this->get("/teacher/quizzes/{$quiz->id}/ai")->assertSee('Writing questions');
        $this->getJson("/teacher/quizzes/{$quiz->id}/ai/status")->assertExactJson(['running' => true]);
        $this->post("/teacher/quizzes/{$quiz->id}/ai", $this->ask(['topic' => 'Optics']))->assertSessionHas('error');
        Queue::assertPushed(GenerateQuestionSuggestions::class, 1);

        $this->travel(GenerationStatus::STALE_AFTER_SECONDS + 1)->seconds();
        $this->getJson("/teacher/quizzes/{$quiz->id}/ai/status")->assertExactJson(['running' => false]);
        $this->post("/teacher/quizzes/{$quiz->id}/ai", $this->ask(['topic' => 'Optics']))->assertSessionDoesntHaveErrors();
        Queue::assertPushed(GenerateQuestionSuggestions::class, 2);
    }

    public function test_a_failed_generation_is_explained_once_and_frees_the_quiz(): void
    {
        $quiz = Quiz::factory()->create();
        $this->fakeGenerator([]);
        $this->actingAs($quiz->teacher);

        $this->post("/teacher/quizzes/{$quiz->id}/ai", $this->ask(['topic' => 'x']));
        $this->get("/teacher/quizzes/{$quiz->id}/ai")->assertSee('Nothing to return.')->assertDontSee('Writing questions');
        $this->get("/teacher/quizzes/{$quiz->id}/ai")->assertDontSee('Nothing to return.');
        $this->getJson("/teacher/quizzes/{$quiz->id}/ai/status")->assertExactJson(['running' => false]);
    }

    public function test_slide_text_is_read_in_presentation_order_and_given_to_the_generator(): void
    {
        $quiz = Quiz::factory()->create();
        $seen = $this->fakeGenerator([]);

        $this->actingAs($quiz->teacher)->post("/teacher/quizzes/{$quiz->id}/ai", $this->ask([
            'slides' => $this->pptx(['Inertia keeps a body moving', 'Force equals mass times acceleration'], order: [2, 1]),
        ]));

        $this->assertSame("Slide 1:\nForce equals mass times acceleration\n\nSlide 2:\nInertia keeps a body moving", $seen->request->material);
    }

    public function test_only_gradable_questions_of_the_requested_types_are_offered(): void
    {
        $quiz = Quiz::factory()->create();
        $right = ['option_text' => 'a', 'is_correct' => true];
        $wrong = ['option_text' => 'b', 'is_correct' => false];
        $this->fakeGenerator([
            ['type' => 'mcq', 'question_text' => 'Good', 'options' => [$right, $wrong]],
            ['type' => 'mcq', 'question_text' => 'Two correct', 'options' => [$right, $right]],
            ['type' => 'mcq', 'question_text' => 'No correct', 'options' => [$wrong, $wrong]],
            ['type' => 'mcq', 'question_text' => '', 'options' => [$right, $wrong]],
            ['type' => 'short', 'question_text' => 'Not asked for'],
            'nonsense',
        ]);

        $this->actingAs($quiz->teacher)->post("/teacher/quizzes/{$quiz->id}/ai", $this->ask(['topic' => 'x']));

        $this->assertSame(['Good'], $quiz->suggestions()->pluck('question_text')->all());
    }

    public function test_accepting_adds_the_question_once_and_rejecting_discards_it(): void
    {
        $quiz = Quiz::factory()->create();
        [$keep, $drop] = QuestionSuggestion::factory()->count(2)->create(['quiz_id' => $quiz->id, 'points' => 3]);
        $this->actingAs($quiz->teacher);

        $this->post("/teacher/suggestions/{$keep->id}/accept")->assertSessionHas('success')->assertRedirectContains("#s{$drop->id}");
        $this->post("/teacher/suggestions/{$keep->id}/accept")->assertNotFound();
        $this->post("/teacher/suggestions/{$drop->id}/reject")->assertRedirect();

        $question = $quiz->questions()->sole();
        $this->assertSame($keep->question_text, $question->question_text);
        $this->assertSame(3.0, (float) $question->points);
        $this->assertSame([true, false], $question->options->pluck('is_correct')->all());
        $this->assertDatabaseCount('question_suggestions', 0);
    }

    public function test_other_teachers_students_and_admins_cannot_use_it(): void
    {
        $suggestion = QuestionSuggestion::factory()->create();
        $quizId = $suggestion->quiz_id;

        $this->actingAs(User::factory()->teacher()->create());
        $this->get("/teacher/quizzes/{$quizId}/ai")->assertNotFound();
        $this->get("/teacher/quizzes/{$quizId}/ai/status")->assertNotFound();
        $this->post("/teacher/quizzes/{$quizId}/ai", $this->ask(['topic' => 'x']))->assertNotFound();
        $this->post("/teacher/suggestions/{$suggestion->id}/accept")->assertNotFound();
        $this->post("/teacher/suggestions/{$suggestion->id}/reject")->assertNotFound();

        foreach ([User::factory()->create(), User::factory()->admin()->create()] as $user) {
            $this->actingAs($user);
            $this->get("/teacher/quizzes/{$quizId}/ai")->assertRedirect($user->homeUrl());
            $this->post("/teacher/suggestions/{$suggestion->id}/accept")->assertRedirect($user->homeUrl());
        }

        $this->assertDatabaseCount('question_suggestions', 1);
        $this->assertDatabaseCount('questions', 0);
    }

    public function test_bad_requests_and_unreadable_files_explain_what_is_wrong(): void
    {
        $quiz = Quiz::factory()->create();
        $this->actingAs($quiz->teacher);
        $url = "/teacher/quizzes/{$quiz->id}/ai";

        $this->post($url, $this->ask([]))->assertSessionHasErrors('topic');
        $this->post($url, $this->ask(['slides' => UploadedFile::fake()->create('notes.pdf', 10)]))->assertSessionHasErrors('slides');
        $this->post($url, $this->ask(['slides' => UploadedFile::fake()->createWithContent('broken.pptx', 'not a zip')]))->assertSessionHasErrors('slides');
        $this->post($url, $this->ask(['slides' => $this->pptx([''])]))->assertSessionHasErrors('slides');

        $this->assertDatabaseCount('question_suggestions', 0);
    }

    public function test_waiting_suggestions_are_capped(): void
    {
        config(['quizora.ai.max_pending' => 3]);
        $quiz = Quiz::factory()->create();
        $this->actingAs($quiz->teacher);

        $this->post("/teacher/quizzes/{$quiz->id}/ai", $this->ask(['topic' => 'x', 'count' => 10]));
        $this->assertSame(3, $quiz->suggestions()->count());
        $this->post("/teacher/quizzes/{$quiz->id}/ai", $this->ask(['topic' => 'x']))->assertSessionHas('error');
        $this->assertSame(3, $quiz->suggestions()->count());
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function ask(array $fields): array
    {
        return [...['count' => 5, 'types' => ['mcq'], 'points' => 1], ...$fields];
    }

    /**
     * Replaces the generator with one that records the request and returns the given questions.
     *
     * @param  list<mixed>  $questions
     */
    private function fakeGenerator(array $questions): object
    {
        $fake = new class($questions) implements QuestionGenerator
        {
            public ?GenerationRequest $request = null;

            public function __construct(private array $questions) {}

            public function generate(GenerationRequest $request): array
            {
                $this->request = $request;

                return $this->questions !== [] ? $this->questions : throw new GenerationFailed('Nothing to return.');
            }

            public function isSample(): bool
            {
                return false;
            }
        };
        $this->app->instance(QuestionGenerator::class, $fake);

        return $fake;
    }

    /**
     * A small real .pptx: one text box per slide, listed in the presentation in the given order.
     *
     * @param  list<string>  $texts
     * @param  list<int>|null  $order
     */
    private function pptx(array $texts, ?array $order = null): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'deck');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $relations = '';
        foreach ($texts as $i => $text) {
            $n = $i + 1;
            $relations .= "<Relationship Id=\"rId{$n}\" Type=\"slide\" Target=\"slides/slide{$n}.xml\"/>";
            $zip->addFromString("ppt/slides/slide{$n}.xml", '<p:sld xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><a:p><a:r><a:t>'.e($text).'</a:t></a:r></a:p></p:sld>');
        }
        $ids = implode('', array_map(fn (int $n): string => '<p:sldId id="'.(255 + $n)."\" r:id=\"rId{$n}\"/>", $order ?? range(1, count($texts))));
        $zip->addFromString('ppt/presentation.xml', "<p:presentation xmlns:p=\"http://schemas.openxmlformats.org/presentationml/2006/main\" xmlns:r=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships\"><p:sldIdLst>{$ids}</p:sldIdLst></p:presentation>");
        $zip->addFromString('ppt/_rels/presentation.xml.rels', "<Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\">{$relations}</Relationships>");
        $zip->close();

        return new UploadedFile($path, 'lecture.pptx', null, null, true);
    }
}
