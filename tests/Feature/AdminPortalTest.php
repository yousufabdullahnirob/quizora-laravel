<?php

namespace Tests\Feature;

use App\Models\Attempt;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPortalTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    public function test_the_overview_works_on_an_empty_platform(): void
    {
        $this->actingAs($this->admin)->get('/admin/dashboard')->assertOk()->assertSee('Admin overview');
    }

    public function test_the_overview_shows_everything_at_once(): void
    {
        $quiz = Quiz::factory()->create(['title' => 'Optics final']);
        Question::factory()->mcq()->create(['quiz_id' => $quiz->id]);
        $done = User::factory()->create(['name' => 'Finished Student']);
        $busy = User::factory()->create(['name' => 'Writing Student']);
        $quiz->schoolClass->students()->attach([$done->id, $busy->id]);
        Attempt::factory()->submitted(3, 4)->create(['quiz_id' => $quiz->id, 'student_id' => $done->id]);
        Attempt::factory()->create(['quiz_id' => $quiz->id, 'student_id' => $busy->id]);

        $this->actingAs($this->admin)->get('/admin/dashboard')->assertOk()
            ->assertViewHas('average', 75)
            ->assertViewHas('classCount', 1)
            ->assertViewHas('running', fn ($running): bool => $running->count() === 1)
            ->assertSee('Optics final')->assertSee('Finished Student')->assertSee('Writing Student')->assertSee($quiz->teacher->name);
    }

    public function test_every_admin_page_renders(): void
    {
        $quiz = Quiz::factory()->create();
        Question::factory()->mcq()->create(['quiz_id' => $quiz->id]);
        $student = User::factory()->create();
        $quiz->schoolClass->students()->attach($student);
        $attempt = Attempt::factory()->submitted()->create(['quiz_id' => $quiz->id, 'student_id' => $student->id]);
        $this->actingAs($this->admin);

        foreach ([
            '/admin/dashboard', '/admin/users', '/admin/users?role=student&q=a', '/admin/classes', "/admin/classes/{$quiz->class_id}",
            '/admin/quizzes', '/admin/quizzes?status=published', "/admin/quizzes/{$quiz->id}", '/admin/attempts',
            '/admin/attempts?status=cancelled', "/admin/attempts/{$attempt->id}", '/profile', "/profile/{$student->id}",
            "/profile/{$quiz->teacher_id}", '/settings', '/notifications', '/schedule',
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_the_admin_manages_accounts(): void
    {
        $this->actingAs($this->admin);
        $this->post('/admin/users', ['name' => 'New Teacher', 'email' => 'T@Example.com', 'role' => 'teacher', 'password' => 'secret123'])->assertSessionHas('success');
        $teacher = User::query()->where('email', 't@example.com')->firstOrFail();

        $this->post("/admin/users/{$teacher->id}/block")->assertSessionHas('success');
        $this->assertTrue($teacher->refresh()->is_blocked);
        $old = $teacher->password;
        $this->post("/admin/users/{$teacher->id}/reset-password")->assertSessionHas('success');
        $this->assertNotSame($old, $teacher->refresh()->password);
        $this->post("/admin/users/{$teacher->id}/delete")->assertRedirect(route('admin.users'));
        $this->assertModelMissing($teacher);
    }

    public function test_the_admin_cannot_lock_themselves_out(): void
    {
        $this->actingAs($this->admin);

        $this->post("/admin/users/{$this->admin->id}/block")->assertSessionHas('error');
        $this->post("/admin/users/{$this->admin->id}/delete")->assertSessionHas('error');

        $this->assertFalse($this->admin->refresh()->is_blocked);
    }

    public function test_teachers_and_students_cannot_manage_accounts(): void
    {
        $victim = User::factory()->create();

        foreach ([User::factory()->teacher()->create(), User::factory()->create()] as $intruder) {
            $this->actingAs($intruder)->post("/admin/users/{$victim->id}/delete")->assertRedirect($intruder->homeUrl());
            $this->actingAs($intruder)->post('/admin/users', ['name' => 'Me', 'email' => 'me@x.com', 'role' => 'admin', 'password' => 'secret123']);
        }

        $this->assertModelExists($victim);
        $this->assertDatabaseMissing('users', ['email' => 'me@x.com']);
    }

    public function test_the_make_admin_command_creates_an_admin(): void
    {
        $this->artisan('quizora:make-admin', ['email' => 'boss@example.com'])
            ->expectsQuestion('Password for the new admin (min. 8 characters)', 'long-password-1')
            ->assertSuccessful();

        $this->assertDatabaseHas('users', ['email' => 'boss@example.com', 'role' => 'admin']);
    }
}
