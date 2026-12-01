<?php

namespace Tests\Feature;

use App\Jobs\AnswerResultsQuestion;
use App\Models\Attempt;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\User;
use App\Services\Ai\Results\ResultsAnalyst;
use App\Services\Ai\Results\ResultsBrief;
use App\Services\Ai\Results\ResultsConversation;
use App\Services\QuizReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ResultsQuestionTest extends TestCase
{
    use RefreshDatabase;

    private Quiz $quiz;

    protected function setUp(): void
    {
        parent::setUp();

        $this->quiz = Quiz::factory()->create(['title' => 'Physics test', 'pass_percent' => 50]);
        Question::query()->create(['quiz_id' => $this->quiz->id, 'type' => 'short', 'question_text' => 'State Newton\'s first law', 'points' => 10]);

        $students = [
            'rina' => ['Rina Akter', '12', fn (User $u) => Attempt::factory()->submitted(8, 10)->create(['quiz_id' => $this->quiz->id, 'student_id' => $u->id])],
            'karim' => ['Karim Hasan', '7', fn (User $u) => Attempt::factory()->submitted(3, 10)->create(['quiz_id' => $this->quiz->id, 'student_id' => $u->id, 'is_late' => true])],
            'sumi' => ['Sumi Das', null, fn (User $u) => Attempt::factory()->create(['quiz_id' => $this->quiz->id, 'student_id' => $u->id])],
            'tanvir' => ['Tanvir Alam', null, fn (User $u) => Attempt::factory()->create(['quiz_id' => $this->quiz->id, 'student_id' => $u->id, 'status' => 'cancelled', 'cancel_reason' => 'tab_hidden', 'cancelled_at' => now()])],
            'nadia' => ['Nadia Islam', null, null],
        ];
        foreach ($students as $key => [$name, $roll, $attempt]) {
            $user = User::factory()->create(['name' => $name, 'roll_no' => $roll, 'email' => "{$key}@school.test"]);
            $this->quiz->schoolClass->students()->attach($user);
            $attempt && $attempt($user);
        }
    }

    public function test_the_brief_holds_the_same_facts_as_the_results_page_without_who_the_students_are(): void
    {
        $brief = ResultsBrief::for($this->quiz, app(QuizReport::class));
        $text = $brief->toText();

        $this->assertStringContainsString('Submitted: 2 of 5 students', $text);
        $this->assertStringContainsString('Not submitted: 3 (taking it right now: 1, exam cancelled: 1)', $text);
        $this->assertStringContainsString('average 55%, highest 80%, lowest 30%', $text);
        $this->assertStringContainsString('Passed: 1 of 2 scored students (50%)', $text);
        $this->assertStringContainsString('- Student 1: 80% (8 of 10 points), passed', $text);
        $this->assertStringContainsString('- Student 2: 30% (3 of 10 points), failed, submitted late', $text);
        $this->assertStringContainsString('- Student 3: taking the exam right now', $text);
        $this->assertStringContainsString('- Student 4: exam cancelled: Left the exam screen', $text);
        $this->assertStringContainsString('- Student 5: has not started', $text);
        $this->assertStringContainsString('Q1 [', $text);
        foreach (['Rina', 'Karim', 'Sumi', 'Tanvir', 'Nadia', 'roll', '@school.test'] as $private) {
            $this->assertStringNotContainsString($private, $text);
        }
    }

    public function test_names_are_swapped_for_labels_and_back(): void
    {
        $other = User::factory()->create(['name' => 'Rina Sultana']);
        $this->quiz->schoolClass->students()->attach($other);
        $brief = ResultsBrief::for($this->quiz, app(QuizReport::class));

        $this->assertSame('Student 2 koto paise? Student 2 ar Student 3?', $brief->hideNames('Karim koto paise? karim hasan ar Sumi Das?'));
        $this->assertSame('Student 1 vs Student 6, and Student 1 or Student 6', $brief->hideNames('Rina Akter vs Rina Sultana, and Rina'), 'a shared first name becomes every matching label');
        $this->assertSame('Karimullah', $brief->hideNames('Karimullah'), 'only whole words are names');
        $this->assertSame('Rina Akter pass korse, Karim Hasan fail.
- Student 99', $brief->showNames('Student 1 pass korse, student 2 fail.
- Student 99'));
    }

    public function test_without_an_ai_service_the_teacher_gets_the_main_numbers(): void
    {
        $this->actingAs($this->quiz->teacher);

        $this->post("/teacher/quizzes/{$this->quiz->id}/ask", ['question' => 'Koijon exam dise?'])
            ->assertRedirect("/teacher/quizzes/{$this->quiz->id}/results?tab=ask#ask");

        $this->get("/teacher/quizzes/{$this->quiz->id}/results?tab=ask")->assertOk()
            ->assertSee('Koijon exam dise?')->assertSee('Submitted: 2 of 5 students')
            ->assertSee('No AI service is connected yet')->assertDontSee('Looking at the results');
    }

    public function test_gemini_answers_from_the_results_and_remembers_the_conversation(): void
    {
        config(['quizora.ai.driver' => 'gemini', 'quizora.ai.keys' => ['test-key', null]]);
        Http::fake(['*' => Http::sequence()
            ->push(['candidates' => [['content' => ['parts' => [['text' => '**2 jon** exam diyeche.']]], 'finishReason' => 'STOP']]])
            ->push(['candidates' => [['content' => ['parts' => [['text' => '- Student 2 (30%)']]], 'finishReason' => 'STOP']]])]);
        $this->actingAs($this->quiz->teacher);

        $this->post("/teacher/quizzes/{$this->quiz->id}/ask", ['question' => 'Koijon exam dise?']);
        $this->post("/teacher/quizzes/{$this->quiz->id}/ask", ['question' => 'Karim chara ar ke fail korse?']);

        $this->get("/teacher/quizzes/{$this->quiz->id}/results?tab=ask")
            ->assertSeeInOrder(['Koijon exam dise?', '2 jon exam diyeche.', 'Karim chara ar ke fail korse?', '- Karim Hasan (30%)'])
            ->assertDontSee('**2 jon**', false)->assertSee('Names, roll numbers and emails are never sent');
        Http::assertSentCount(2);
        Http::assertSent(function (Request $request): bool {
            $prompt = $request['contents'][0]['parts'][0]['text'];

            return str_contains($prompt, "Teacher's question: Student 2 chara ar ke fail korse?")
                && str_contains($prompt, "Teacher: Koijon exam dise?\nYou: 2 jon exam diyeche.")
                && str_contains($prompt, '- Student 2: 30%')
                && ! str_contains($prompt, 'Karim') && ! str_contains($prompt, 'roll') && ! str_contains($prompt, '@school.test')
                && ! isset($request['generationConfig']['responseSchema']);
        });
    }

    public function test_a_failure_is_shown_with_the_question(): void
    {
        config(['quizora.ai.driver' => 'gemini', 'quizora.ai.keys' => ['test-key', null]]);
        Http::fake(['*' => Http::response(['error' => ['message' => 'Quota exceeded']], 429)]);
        $this->actingAs($this->quiz->teacher);

        $this->post("/teacher/quizzes/{$this->quiz->id}/ask", ['question' => 'Average koto?']);

        $this->get("/teacher/quizzes/{$this->quiz->id}/results?tab=ask")
            ->assertSee('Average koto?')->assertSee('usage limit')->assertDontSee('Looking at the results');
    }

    public function test_one_question_at_a_time_and_the_conversation_can_be_cleared(): void
    {
        Queue::fake();
        $this->actingAs($this->quiz->teacher);
        $ask = fn (string $q) => $this->post("/teacher/quizzes/{$this->quiz->id}/ask", ['question' => $q]);

        $ask('First?')->assertSessionMissing('error');
        $ask('Second?')->assertSessionHas('error');
        Queue::assertPushed(AnswerResultsQuestion::class, 1);
        $this->get("/teacher/quizzes/{$this->quiz->id}/results?tab=ask")->assertSee('First?')->assertDontSee('Second?')
            ->assertSee('Looking at the results')->assertSee("/teacher/quizzes/{$this->quiz->id}/ask/status", false);
        $this->getJson("/teacher/quizzes/{$this->quiz->id}/ask/status")->assertExactJson(['running' => true]);
        $this->post("/teacher/quizzes/{$this->quiz->id}/ask/clear")->assertSessionHas('error');

        (new AnswerResultsQuestion($this->quiz->id, 'First?'))->handle(...array_map(app(...), [
            ResultsAnalyst::class, ResultsConversation::class, QuizReport::class,
        ]));
        $this->getJson("/teacher/quizzes/{$this->quiz->id}/ask/status")->assertExactJson(['running' => false]);

        $this->post("/teacher/quizzes/{$this->quiz->id}/ask/clear")->assertSessionHas('info');
        $this->get("/teacher/quizzes/{$this->quiz->id}/results?tab=ask")->assertDontSee('First?')->assertSee('Ask about these results');
        $this->post("/teacher/quizzes/{$this->quiz->id}/ask", ['question' => ''])->assertSessionHasErrors('question');
    }

    public function test_only_the_quiz_owner_can_ask(): void
    {
        $other = User::factory()->teacher()->create();
        $student = $this->quiz->schoolClass->students()->first();

        $this->actingAs($other)->post("/teacher/quizzes/{$this->quiz->id}/ask", ['question' => 'x'])->assertNotFound();
        $this->actingAs($other)->getJson("/teacher/quizzes/{$this->quiz->id}/ask/status")->assertNotFound();
        $this->actingAs($student)->post("/teacher/quizzes/{$this->quiz->id}/ask", ['question' => 'x'])->assertRedirect($student->homeUrl());
        $this->assertSame([], app(ResultsConversation::class)->entries($this->quiz->id));
    }
}
