<?php

namespace Tests\Feature;

use App\Models\Attempt;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SharedPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_data_gives_working_pages_for_students(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = User::query()->where('email', 'student@quizora.app')->firstOrFail();
        $class = $student->joinedClasses()->firstOrFail();
        $quiz = $class->quizzes()->where('title', 'like', 'Chapter 3%')->firstOrFail();
        $this->actingAs($student);

        foreach (['/student/dashboard', '/student/classes', "/student/classes/{$class->id}", '/student/quizzes', '/student/quizzes?tab=upcoming', "/student/quizzes/{$quiz->id}", '/student/results', '/student/leaderboard', '/profile', "/profile/{$class->teacher_id}", '/settings', '/notifications', '/schedule'] as $url) {
            $this->get($url)->assertOk();
        }

        // A full exam with every question type, then the pages that show results.
        $this->post("/student/quizzes/{$quiz->id}/start");
        $attempt = Attempt::query()->firstOrFail();
        $this->get("/student/attempts/{$attempt->id}/take")->assertOk()->assertSee('data-deadline', false);
        $this->postJson("/student/api/attempts/{$attempt->id}/begin", ['token' => 'a']);
        $answers = $quiz->questions()->with('options')->get()->mapWithKeys(fn ($q): array => [
            "q{$q->id}" => $q->type === 'short' ? 'third law' : $q->options->where('is_correct', true)->pluck('id')->map(fn ($id) => (string) $id)->values()->all(),
        ])->all();
        $this->post("/student/attempts/{$attempt->id}/submit", ['ans' => $answers])->assertSessionHas('success');
        $this->assertTrue($attempt->refresh()->needs_grading);

        foreach (['/student/dashboard', "/student/attempts/{$attempt->id}", '/student/results', '/student/leaderboard', '/profile'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_notifications_can_be_read_and_cleared(): void
    {
        $user = User::factory()->create();
        $note = $user->inbox()->create(['title' => 'Hi', 'type' => 'info']);
        $this->actingAs($user);

        $this->getJson('/api/notifications')->assertJson(['unread' => 1, 'items' => [['title' => 'Hi']]]);
        $this->post("/api/notifications/{$note->id}/read")->assertJson(['ok' => true]);
        $this->getJson('/api/notifications')->assertJson(['unread' => 0]);
        $this->post('/notifications/clear');
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_profile_photo_and_password_can_be_changed(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->post('/settings/profile', ['name' => 'Renamed', 'avatar' => UploadedFile::fake()->image('me.png')])->assertSessionHas('success');
        $path = public_path('uploads/avatars/'.$user->refresh()->avatar);
        $this->assertFileExists($path);
        File::delete($path);
        $this->post('/settings/profile', ['name' => 'Renamed', 'avatar' => UploadedFile::fake()->create('x.php', 10)])->assertSessionHasErrors('avatar');

        $this->post('/settings/password', ['current_password' => 'nope', 'new_password' => 'newpass1', 'confirm' => 'newpass1'])->assertSessionHasErrors('current_password');
        $this->post('/settings/password', ['current_password' => 'password', 'new_password' => 'newpass1', 'confirm' => 'newpass1'])->assertSessionHas('success');
    }
}
