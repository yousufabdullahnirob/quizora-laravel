<?php

namespace Tests\Feature;

use App\Models\Attempt;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\User;
use App\Services\Reminders;
use App\Services\ServerUptime;
use Carbon\CarbonInterface;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ExamTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private Quiz $quiz;

    private Question $question;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->student = User::factory()->create();
        $this->quiz = Quiz::factory()->create(['time_limit_minutes' => 25, 'max_attempts' => 3]);
        $this->quiz->schoolClass->students()->attach($this->student);
        $this->question = Question::factory()->mcq()->create(['quiz_id' => $this->quiz->id]);
    }

    public function test_the_student_gets_exactly_the_teachers_time_even_close_to_the_deadline(): void
    {
        $this->quiz->update(['end_time' => now()->addMinutes(5)]);

        $attempt = $this->start();

        $this->assertSame(25 * 60, (int) $attempt->started_at->diffInSeconds($attempt->deadline_at));

        // The quiz deadline passes, but this student's own time has not.
        $this->travel(20)->minutes();
        $this->connected($attempt);
        $this->answer($attempt, 0)->assertOk()->assertJson(['ok' => true]);
        $this->post("/student/attempts/{$attempt->id}/submit", ['auto' => '0']);
        $attempt->refresh();
        $this->assertSame('submitted', $attempt->status);
        $this->assertFalse($attempt->is_late);
        $this->assertSame(1.0, $attempt->score);
    }

    public function test_nobody_can_start_after_the_deadline(): void
    {
        $this->quiz->update(['end_time' => now()->subMinute()]);

        $this->actingAs($this->student)->post("/student/quizzes/{$this->quiz->id}/start")
            ->assertRedirect(route('student.quizzes.show', $this->quiz->id));

        $this->assertDatabaseCount('attempts', 0);
    }

    public function test_a_student_may_submit_before_the_time_ends(): void
    {
        $attempt = $this->start();
        $this->travel(2)->minutes();
        $this->connected($attempt);

        $this->post("/student/attempts/{$attempt->id}/submit", ['ans' => ["q{$this->question->id}" => (string) $this->option(0)]])
            ->assertRedirect(route('student.attempts.show', $attempt->id));

        $attempt->refresh();
        $this->assertSame('submitted', $attempt->status);
        $this->assertSame(1.0, $attempt->score);
        $this->assertFalse($attempt->auto_submitted);
        $this->get("/student/attempts/{$attempt->id}")->assertOk()->assertSee('Perfect score');
    }

    public function test_nothing_is_accepted_after_the_time_ends(): void
    {
        $attempt = $this->start();
        $this->travel(25 * 60 + 6)->seconds();
        $this->connected($attempt, $attempt->deadline_at);

        $this->answer($attempt, 0)->assertJson(['submitted' => true]);

        $attempt->refresh();
        $this->assertSame('submitted', $attempt->status);
        $this->assertSame(0.0, $attempt->score);
        $this->assertTrue($attempt->auto_submitted);
        $this->assertTrue($attempt->submitted_at->equalTo($attempt->deadline_at));
    }

    public function test_a_late_manual_submit_ignores_new_answers(): void
    {
        $attempt = $this->start();
        $this->travel(26)->minutes();
        $this->connected($attempt, $attempt->deadline_at);

        $this->post("/student/attempts/{$attempt->id}/submit", ['ans' => ["q{$this->question->id}" => (string) $this->option(0)]]);

        $attempt->refresh();
        $this->assertSame(0.0, $attempt->score);
        $this->assertTrue($attempt->submitted_at->equalTo($attempt->deadline_at));
    }

    public function test_the_scheduler_submits_an_exam_that_stayed_connected_to_the_end(): void
    {
        $attempt = $this->start();

        $this->travel(24)->minutes();
        $this->connected($attempt);
        app(Reminders::class)->run();
        $this->assertSame('in_progress', $attempt->refresh()->status);

        $this->travel(2)->minutes();
        $this->connected($attempt, $attempt->deadline_at);
        app(Reminders::class)->run();
        $this->assertSame('submitted', $attempt->refresh()->status);
    }

    public function test_check_ins_keep_the_exam_running(): void
    {
        $attempt = $this->start();

        foreach (range(1, 6) as $i) {
            $this->travel(8)->seconds();
            $this->serverStayedUp();
            $this->postJson("/student/api/attempts/{$attempt->id}/ping")->assertJson(['ok' => true]);
        }
        app(Reminders::class)->run();

        $this->assertSame('in_progress', $attempt->refresh()->status);
    }

    public function test_the_scheduler_cancels_an_exam_that_went_silent(): void
    {
        $attempt = $this->start();

        $this->travel(9)->seconds();
        $this->serverStayedUp();
        app(Reminders::class)->run();
        $this->assertSame('in_progress', $attempt->refresh()->status);

        $this->travel(2)->seconds();
        $this->serverStayedUp();
        app(Reminders::class)->run();

        $this->assertSame('cancelled', $attempt->refresh()->status);
        $this->assertSame('connection_lost', $attempt->cancel_reason);
    }

    public function test_coming_back_after_a_long_silence_cancels_instead_of_saving_or_submitting(): void
    {
        foreach (['answer', 'submit', 'ping'] as $action) {
            $this->quiz = Quiz::factory()->create(['class_id' => $this->quiz->class_id]);
            $this->question = Question::factory()->mcq()->create(['quiz_id' => $this->quiz->id]);
            $attempt = $this->start();
            $this->travel(11)->seconds();
            $this->serverStayedUp();

            match ($action) {
                'answer' => $this->answer($attempt, 0),
                'submit' => $this->post("/student/attempts/{$attempt->id}/submit"),
                'ping' => $this->postJson("/student/api/attempts/{$attempt->id}/ping")->assertJson(['ok' => false]),
            };

            $this->assertSame('connection_lost', $attempt->refresh()->cancel_reason, $action);
            $this->assertDatabaseMissing('answers', ['attempt_id' => $attempt->id]);
        }
    }

    public function test_a_disconnected_exam_is_not_submitted_when_its_time_ends(): void
    {
        $attempt = $this->start();

        // Gone for the whole exam, then back long after it ended, on any page.
        $this->travel(1)->hours();
        $this->serverStayedUp();
        $this->get('/student/dashboard', ['Accept' => 'text/html']);

        $this->assertSame('cancelled', $attempt->refresh()->status);
        $this->assertSame('connection_lost', $attempt->cancel_reason);
    }

    public function test_the_exam_page_may_report_that_it_went_offline(): void
    {
        $attempt = $this->start();

        $this->postJson("/student/api/attempts/{$attempt->id}/violation", ['reason' => 'connection_lost', 'ago' => 3000]);

        $this->assertSame('connection_lost', $attempt->refresh()->cancel_reason);
    }

    public function test_a_cancelled_exam_cannot_be_retaken(): void
    {
        $attempt = $this->start();
        $this->postJson("/student/api/attempts/{$attempt->id}/violation", ['reason' => 'tab_hidden']);

        $this->post("/student/quizzes/{$this->quiz->id}/start")->assertRedirect(route('student.quizzes.show', $this->quiz->id))
            ->assertSessionHas('error');
        $this->get("/student/quizzes/{$this->quiz->id}")->assertSee('no retake')->assertDontSee('Start another attempt');
        $this->assertDatabaseCount('attempts', 1);
    }

    public function test_removing_the_cancellation_gives_the_remaining_attempts_back(): void
    {
        $attempt = $this->start();
        $this->postJson("/student/api/attempts/{$attempt->id}/violation", ['reason' => 'tab_hidden']);
        $this->actingAs($this->quiz->teacher)->post("/teacher/attempts/{$attempt->id}/restore");

        $this->start();

        $this->assertDatabaseCount('attempts', 2);
    }

    public function test_questions_are_handed_over_only_after_the_student_enters(): void
    {
        $attempt = $this->start(enter: false);

        $this->get("/student/attempts/{$attempt->id}/take")->assertOk()->assertSee('Enter exam')
            ->assertDontSee($this->question->question_text)->assertDontSee('Also wrong')
            ->assertHeader('Cache-Control', 'no-store, private');

        $html = $this->postJson("/student/api/attempts/{$attempt->id}/begin", ['token' => 'tab-1'])->assertOk()->json('questions');
        $this->assertStringContainsString(e($this->question->question_text), $html);
        $this->assertStringContainsString('Also wrong', $html);
        $this->assertStringNotContainsString('correct', $html);
    }

    public function test_leaving_before_pressing_enter_also_cancels(): void
    {
        $attempt = $this->start(enter: false);

        $this->postJson("/student/api/attempts/{$attempt->id}/violation", ['reason' => 'tab_hidden']);

        $this->assertSame('cancelled', $attempt->refresh()->status);
        $this->postJson("/student/api/attempts/{$attempt->id}/begin", ['token' => 'tab-1'])->assertJson(['ok' => false])->assertJsonMissingPath('questions');
    }

    public function test_an_exam_cancelled_before_it_was_entered_never_shows_the_questions(): void
    {
        $attempt = $this->start(enter: false);
        $this->get('/student/dashboard', ['Accept' => 'text/html']);

        $this->assertSame('cancelled', $attempt->refresh()->status);
        $this->get("/student/attempts/{$attempt->id}/take")->assertRedirect(route('student.attempts.show', $attempt->id));
    }

    public function test_leaving_the_exam_screen_cancels_it(): void
    {
        $attempt = $this->start();

        $this->postJson("/student/api/attempts/{$attempt->id}/violation", ['reason' => 'tab_hidden'])->assertJson(['ok' => true]);

        $this->assertSame('cancelled', $attempt->refresh()->status);
        $this->assertSame('tab_hidden', $attempt->cancel_reason);
        $this->get("/student/attempts/{$attempt->id}")->assertOk()->assertSee('Exam cancelled')->assertDontSee($this->question->question_text);
        $this->get("/student/attempts/{$attempt->id}/take")->assertRedirect(route('student.attempts.show', $attempt->id));
    }

    public function test_reloading_the_exam_page_cancels_it(): void
    {
        $attempt = $this->start();

        $this->get("/student/attempts/{$attempt->id}/take")->assertRedirect(route('student.attempts.show', $attempt->id));

        $this->assertSame('reopened', $attempt->refresh()->cancel_reason);
    }

    public function test_opening_another_page_cancels_it_but_background_requests_do_not(): void
    {
        $attempt = $this->start();

        $this->getJson('/api/notifications')->assertOk();
        $this->assertSame('in_progress', $attempt->refresh()->status);

        $this->get('/student/dashboard', ['Accept' => 'text/html'])->assertOk();
        $this->assertSame('other_page', $attempt->refresh()->cancel_reason);
    }

    public function test_the_teacher_can_remove_a_cancellation(): void
    {
        $attempt = $this->start();
        $this->answer($attempt, 0);
        $this->postJson("/student/api/attempts/{$attempt->id}/violation", ['reason' => 'focus_lost']);

        $this->actingAs($this->quiz->teacher)->post("/teacher/attempts/{$attempt->id}/restore")->assertSessionHas('success');

        $this->assertSame('submitted', $attempt->refresh()->status);
        $this->assertSame(1.0, $attempt->score);
    }

    public function test_answers_are_refused_before_the_exam_is_entered(): void
    {
        $attempt = $this->start(enter: false);

        $this->answer($attempt, 0)->assertStatus(409);
    }

    public function test_another_student_cannot_touch_the_attempt(): void
    {
        $attempt = $this->start();

        $this->actingAs(User::factory()->create());

        $this->get("/student/attempts/{$attempt->id}")->assertNotFound();
        $this->answer($attempt, 0)->assertNotFound();
        $this->post("/student/attempts/{$attempt->id}/submit")->assertNotFound();
    }

    public function test_results_stay_hidden_until_nobody_can_still_be_answering(): void
    {
        $this->quiz->update(['show_results' => 'after_deadline', 'end_time' => now()->addMinutes(5)]);

        $this->travel(10)->minutes();
        $this->assertFalse($this->quiz->resultsVisible());
        app(Reminders::class)->run();
        $this->assertFalse($this->quiz->refresh()->results_notified);

        $this->travel(21)->minutes();
        $this->assertTrue($this->quiz->resultsVisible());
        app(Reminders::class)->run();
        $this->assertTrue($this->quiz->refresh()->results_notified);
    }

    private function start(bool $enter = true): Attempt
    {
        $this->actingAs($this->student)->post("/student/quizzes/{$this->quiz->id}/start");
        $attempt = Attempt::query()->latest('id')->firstOrFail();
        if ($enter) {
            $this->postJson("/student/api/attempts/{$attempt->id}/begin", ['token' => 'tab-1'])->assertJson(['ok' => true]);
        }

        return $attempt;
    }

    public function test_server_downtime_cancels_nobody_and_the_lost_time_is_returned(): void
    {
        $attempt = $this->start();
        $deadline = $attempt->deadline_at->copy();

        // Nothing reaches the server for five minutes, because the server itself is down.
        $this->travel(5)->minutes();
        $this->postJson("/student/api/attempts/{$attempt->id}/ping")->assertJson(['ok' => true]);

        $attempt->refresh();
        $this->assertSame('in_progress', $attempt->status);
        $this->assertSame(300, (int) $deadline->diffInSeconds($attempt->deadline_at));
        $this->answer($attempt, 0)->assertJson(['ok' => true]);
    }

    public function test_the_scheduler_closes_nothing_while_the_server_is_down(): void
    {
        $attempt = $this->start();

        $this->travel(1)->hours();
        app(Reminders::class)->run();

        $this->assertSame('in_progress', $attempt->refresh()->status);
    }

    public function test_downtime_does_not_excuse_silence_that_continues_afterwards(): void
    {
        $attempt = $this->start();
        $this->travel(2)->minutes();
        app(ServerUptime::class)->beat();

        $this->travel(11)->seconds();
        $this->serverStayedUp();
        app(Reminders::class)->run();

        $this->assertSame('connection_lost', $attempt->refresh()->cancel_reason);
    }

    public function test_the_monitor_records_a_reachable_server(): void
    {
        Http::fake(['*' => Http::sequence()->push('ok', 200)->push('down', 500)]);
        $uptime = app(ServerUptime::class);
        $this->assertFalse($uptime->monitorRunning());

        $this->assertTrue($uptime->probe());
        $this->assertTrue($uptime->monitorRunning());
        $this->travel(1)->minutes();
        $this->assertFalse($uptime->probe());
        $this->assertTrue($uptime->isDown());
    }

    public function test_the_scheduled_probe_does_not_report_a_down_site_as_its_own_failure(): void
    {
        Http::fake(['*' => Http::response('down', 500)]);
        $probe = collect(app(Schedule::class)->events())->first(fn (Event $event): bool => $event->description === 'quizora:probe');

        $probe->run($this->app);

        $this->assertSame(0, $probe->exitCode);
    }

    public function test_a_student_asks_and_the_teacher_allows_a_new_exam_from_the_beginning(): void
    {
        $this->quiz->update(['max_attempts' => 1, 'end_time' => now()->addMinute()]);
        $first = $this->start();
        $this->answer($first, 0);
        $this->postJson("/student/api/attempts/{$first->id}/violation", ['reason' => 'connection_lost']);

        $this->get("/student/attempts/{$first->id}")->assertSee('Ask my teacher');
        $this->post("/student/attempts/{$first->id}/request-retake")->assertSessionHas('success');
        $this->assertDatabaseHas('notifications', ['user_id' => $this->quiz->teacher_id, 'link' => "/teacher/attempts/{$first->id}"]);

        // The teacher answers after the quiz deadline has already passed.
        $this->travel(2)->hours();
        $this->actingAs($this->quiz->teacher)->get("/teacher/attempts/{$first->id}")->assertSee('asked for a new chance')->assertSee('Allow a new exam');
        $this->post("/teacher/attempts/{$first->id}/retake")->assertSessionHas('success');

        $this->actingAs($this->student)->get("/student/quizzes/{$this->quiz->id}")->assertSee('new chance')->assertSee('Start quiz');
        $second = $this->start();
        $this->assertSame(2, $second->attempt_number);
        $this->assertSame(25 * 60, (int) $second->started_at->diffInSeconds($second->deadline_at));
        $this->assertDatabaseMissing('answers', ['attempt_id' => $second->id]);

        $this->post("/student/attempts/{$second->id}/submit", ['ans' => ["q{$this->question->id}" => (string) $this->option(0)]]);
        $this->assertFalse($second->refresh()->is_late);
        $this->assertSame(1.0, $second->score);

        // The chance is used up.
        $this->post("/student/quizzes/{$this->quiz->id}/start");
        $this->assertDatabaseCount('attempts', 2);
    }

    public function test_a_new_exam_that_is_cancelled_again_blocks_the_quiz(): void
    {
        $first = $this->start();
        $this->postJson("/student/api/attempts/{$first->id}/violation", ['reason' => 'connection_lost']);
        $this->actingAs($this->quiz->teacher)->post("/teacher/attempts/{$first->id}/retake");
        $second = $this->start();
        $this->postJson("/student/api/attempts/{$second->id}/violation", ['reason' => 'tab_hidden']);

        $this->post("/student/quizzes/{$this->quiz->id}/start")->assertSessionHas('error');

        $this->assertDatabaseCount('attempts', 2);
    }

    public function test_a_new_exam_is_only_for_connection_problems(): void
    {
        $attempt = $this->start();
        $this->postJson("/student/api/attempts/{$attempt->id}/violation", ['reason' => 'tab_hidden']);

        $this->get("/student/attempts/{$attempt->id}")->assertDontSee('Ask my teacher');
        $this->actingAs($this->quiz->teacher)->post("/teacher/attempts/{$attempt->id}/retake")->assertSessionHas('error');

        $this->assertNull($attempt->refresh()->retake_until);
    }

    public function test_only_the_quiz_teacher_or_an_admin_can_allow_a_new_exam(): void
    {
        $attempt = $this->start();
        $this->postJson("/student/api/attempts/{$attempt->id}/violation", ['reason' => 'connection_lost']);

        $this->post("/teacher/attempts/{$attempt->id}/retake");
        $this->actingAs(User::factory()->teacher()->create())->post("/teacher/attempts/{$attempt->id}/retake")->assertNotFound();
        $this->assertNull($attempt->refresh()->retake_until);

        $this->actingAs(User::factory()->admin()->create())->post("/admin/attempts/{$attempt->id}/retake")->assertSessionHas('success');
        $this->assertNotNull($attempt->refresh()->retake_until);
    }

    public function test_one_button_allows_a_new_exam_to_everyone_cut_off_by_the_connection(): void
    {
        $cutOff = User::factory()->count(3)->create()->map(fn (User $s): Attempt => $this->cancelled($s, 'connection_lost'));
        $left = $this->cancelled(User::factory()->create(), 'tab_hidden');
        $asked = $cutOff->first();
        $asked->update(['retake_requested_at' => now()]);
        $this->actingAs($this->quiz->teacher);

        $this->get("/teacher/quizzes/{$this->quiz->id}/results")->assertSee('Allow a new exam for all 3')
            ->assertSee($asked->student->name.' (asked)');
        $this->post("/teacher/quizzes/{$this->quiz->id}/retake-all")->assertSessionHas('success', '3 students can now take the exam again.');

        foreach ($cutOff as $attempt) {
            $this->assertTrue($attempt->refresh()->hasOpenRetake());
            $this->assertDatabaseHas('notifications', ['user_id' => $attempt->student_id, 'type' => 'quiz']);
        }
        $this->assertNull($left->refresh()->retake_until);
        $this->get("/teacher/quizzes/{$this->quiz->id}/results")->assertDontSee('Allow a new exam for all');
        $this->post("/teacher/quizzes/{$this->quiz->id}/retake-all")->assertSessionHas('info');
        $this->assertDatabaseCount('notifications', 3);
    }

    public function test_the_all_at_once_button_needs_an_open_quiz(): void
    {
        $attempt = $this->cancelled($this->student, 'connection_lost');
        $this->quiz->update(['status' => 'closed']);

        $this->actingAs($this->quiz->teacher)->get("/teacher/quizzes/{$this->quiz->id}/results")->assertSee('Reopen the quiz');
        $this->post("/teacher/quizzes/{$this->quiz->id}/retake-all")->assertSessionHas('error');

        $this->assertNull($attempt->refresh()->retake_until);
    }

    public function test_only_the_quiz_teacher_or_an_admin_can_use_the_all_at_once_button(): void
    {
        $attempt = $this->cancelled($this->student, 'connection_lost');

        $this->actingAs($this->student)->post("/teacher/quizzes/{$this->quiz->id}/retake-all");
        $this->actingAs(User::factory()->teacher()->create())->post("/teacher/quizzes/{$this->quiz->id}/retake-all")->assertNotFound();
        $this->assertNull($attempt->refresh()->retake_until);

        $this->actingAs(User::factory()->admin()->create())->get("/admin/quizzes/{$this->quiz->id}")->assertSee('Allow a new exam for all 1');
        $this->post("/admin/quizzes/{$this->quiz->id}/retake-all")->assertSessionHas('success');
        $this->assertNotNull($attempt->refresh()->retake_until);
    }

    private function cancelled(User $student, string $reason): Attempt
    {
        $this->quiz->schoolClass->students()->syncWithoutDetaching([$student->id]);

        return Attempt::factory()->create([
            'quiz_id' => $this->quiz->id, 'student_id' => $student->id,
            'status' => 'cancelled', 'cancel_reason' => $reason, 'cancelled_at' => now(),
        ]);
    }

    /**
     * Time passed in a test while the server was running normally.
     */
    private function serverStayedUp(): void
    {
        Cache::forever(ServerUptime::PULSE, now()->getTimestamp());
    }

    /**
     * Pretends the exam page has kept checking in (until now, or until the given moment).
     */
    private function connected(Attempt $attempt, ?CarbonInterface $until = null): void
    {
        $this->serverStayedUp();
        $attempt->newQuery()->whereKey($attempt->id)->update(['last_seen_at' => $until ?? now()]);
    }

    private function option(int $index): int
    {
        return $this->question->options()->get()[$index]->id;
    }

    private function answer(Attempt $attempt, int $index): TestResponse
    {
        return $this->postJson("/student/api/attempts/{$attempt->id}/answer", ['question_id' => $this->question->id, 'selected' => [$this->option($index)]]);
    }
}
