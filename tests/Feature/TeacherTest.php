<?php

namespace Tests\Feature;

use App\Models\Attempt;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_teacher_creates_a_class_a_timed_quiz_and_publishes_it(): void
    {
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->create();
        $this->actingAs($teacher);

        $this->post('/teacher/classes', ['name' => 'Physics A', 'color' => 'blue'])->assertSessionHasNoErrors();
        $class = SchoolClass::query()->firstOrFail();
        $this->post("/teacher/classes/{$class->id}/members/add", ['emails' => $student->email])->assertSessionHas('success');

        $this->post('/teacher/quizzes', ['class_id' => $class->id, 'title' => 'Motion', 'time_limit_minutes' => '7', 'max_attempts' => '1', 'show_results' => 'immediately'])
            ->assertSessionHasNoErrors();
        $quiz = Quiz::query()->firstOrFail();
        $this->assertSame(7, $quiz->time_limit_minutes);

        $this->post("/teacher/quizzes/{$quiz->id}/status", ['action' => 'publish'])->assertSessionHas('error');
        $this->post("/teacher/quizzes/{$quiz->id}/questions", ['type' => 'mcq', 'question_text' => 'Unit of force?', 'points' => 1, 'options' => ['Joule', 'Newton'], 'correct' => ['1']])
            ->assertSessionHasNoErrors();
        $this->assertTrue($quiz->questions()->first()->options->last()->is_correct);
        $this->post("/teacher/quizzes/{$quiz->id}/import", ['text' => "1. Pick two\n*a) x\n*b) y\nc) z\n\n2. Sky is blue\nAnswer: True\n\n3. Cell powerhouse\n= mitochondria", 'points' => 2]);
        $this->assertSame(['mcq', 'multi', 'truefalse', 'short'], $quiz->questions()->pluck('type')->all());

        $this->post("/teacher/quizzes/{$quiz->id}/status", ['action' => 'publish'])->assertSessionHas('success');
        $this->assertDatabaseHas('notifications', ['user_id' => $student->id, 'type' => 'quiz']);
        $this->actingAs($student)->get('/student/quizzes')->assertOk()->assertSee('Motion')->assertSee('7 min');
    }

    public function test_every_teacher_page_renders(): void
    {
        $quiz = Quiz::factory()->create(['end_time' => now()->addDay()]);
        $question = Question::factory()->mcq()->create(['quiz_id' => $quiz->id]);
        $student = User::factory()->create();
        $quiz->schoolClass->students()->attach($student);
        $attempt = Attempt::factory()->submitted()->create(['quiz_id' => $quiz->id, 'student_id' => $student->id]);
        $quiz->schoolClass->announcements()->create(['teacher_id' => $quiz->teacher_id, 'title' => 'Hello']);
        $this->actingAs($quiz->teacher);

        foreach ([
            '/teacher/dashboard', '/teacher/classes', "/teacher/classes/{$quiz->class_id}", '/teacher/quizzes', '/teacher/quizzes/new',
            "/teacher/quizzes/{$quiz->id}/edit", "/teacher/quizzes/{$quiz->id}/questions", "/teacher/quizzes/{$quiz->id}/results",
            "/teacher/quizzes/{$quiz->id}/results?tab=missing", "/teacher/quizzes/{$quiz->id}/results?tab=late",
            "/teacher/quizzes/{$quiz->id}/results?tab=questions", '/teacher/grading', "/teacher/attempts/{$attempt->id}",
            '/profile', "/profile/{$student->id}", '/settings', '/notifications', '/schedule',
        ] as $url) {
            $this->get($url)->assertOk();
        }
        $this->post("/teacher/quizzes/{$quiz->id}/duplicate")->assertSessionHas('success');
        $this->post("/teacher/questions/{$question->id}/move", ['dir' => 'up'])->assertRedirect();
        $this->assertStringContainsString($student->email, $this->get("/teacher/quizzes/{$quiz->id}/export.csv")->assertOk()->streamedContent());
    }

    public function test_submission_counts_count_each_student_once(): void
    {
        $quiz = Quiz::factory()->create();
        [$first, $second] = User::factory()->count(2)->create();
        Attempt::factory()->submitted()->create(['quiz_id' => $quiz->id, 'student_id' => $first->id]);
        Attempt::factory()->submitted()->create(['quiz_id' => $quiz->id, 'student_id' => $first->id, 'attempt_number' => 2]);
        Attempt::factory()->submitted()->create(['quiz_id' => $quiz->id, 'student_id' => $second->id]);
        Attempt::factory()->create(['quiz_id' => $quiz->id]);
        $this->actingAs($quiz->teacher);

        foreach (['/teacher/dashboard' => 'live', '/teacher/quizzes' => 'quizzes', "/teacher/classes/{$quiz->class_id}" => 'quizzes'] as $url => $key) {
            $this->get($url)->assertViewHas($key, fn ($quizzes): bool => (int) $quizzes->first()->submitted_count === 2);
        }
    }

    public function test_a_teacher_cannot_reach_another_teachers_work(): void
    {
        $quiz = Quiz::factory()->create();
        $question = Question::factory()->create(['quiz_id' => $quiz->id]);
        $attempt = Attempt::factory()->submitted()->create(['quiz_id' => $quiz->id]);
        $other = User::factory()->teacher()->create();
        $this->actingAs($other);

        $this->get("/teacher/classes/{$quiz->class_id}")->assertNotFound();
        $this->get("/teacher/quizzes/{$quiz->id}/results")->assertNotFound();
        $this->post("/teacher/quizzes/{$quiz->id}/delete")->assertNotFound();
        $this->post("/teacher/questions/{$question->id}/delete")->assertNotFound();
        $this->get("/teacher/attempts/{$attempt->id}")->assertNotFound();
        $this->get("/profile/{$attempt->student_id}")->assertForbidden();
        $this->post('/teacher/quizzes', ['class_id' => $quiz->class_id, 'title' => 'x', 'max_attempts' => 1, 'show_results' => 'immediately'])
            ->assertSessionHasErrors('class_id');
    }

    public function test_hand_grading_a_short_answer_updates_the_score(): void
    {
        $quiz = Quiz::factory()->create();
        $question = Question::factory()->create(['quiz_id' => $quiz->id, 'points' => 2]);
        $attempt = Attempt::factory()->submitted(0, 2)->create(['quiz_id' => $quiz->id, 'needs_grading' => true]);
        $attempt->answers()->create(['question_id' => $question->id, 'answer_text' => 'Because of inertia']);

        $this->actingAs($quiz->teacher)->post("/teacher/attempts/{$attempt->id}/grade", [
            'points' => ["q{$question->id}" => '1.5'], 'feedback' => ["q{$question->id}" => 'Good'],
        ])->assertSessionHas('success');

        $attempt->refresh();
        $this->assertSame(1.5, $attempt->score);
        $this->assertFalse($attempt->needs_grading);
        $this->assertDatabaseHas('notifications', ['user_id' => $attempt->student_id, 'type' => 'result']);
    }

    public function test_editing_the_correct_option_regrades_submissions(): void
    {
        $quiz = Quiz::factory()->create();
        $question = Question::factory()->mcq()->create(['quiz_id' => $quiz->id]);
        $second = $question->options->get(1) ?? $question->options()->get()->get(1);
        $attempt = Attempt::factory()->submitted(0, 1)->create(['quiz_id' => $quiz->id]);
        $attempt->answers()->create(['question_id' => $question->id, 'selected_options' => (string) $second->id, 'is_correct' => false, 'points_awarded' => 0]);

        $this->actingAs($quiz->teacher)->post("/teacher/questions/{$question->id}/edit", [
            'type' => 'mcq', 'question_text' => 'Q', 'points' => 1, 'options' => ['Right', 'Wrong', 'Also wrong'], 'correct' => ['1'],
        ])->assertSessionHasNoErrors();

        $this->assertSame(1.0, $attempt->refresh()->score);
    }
}
