<?php

namespace Database\Seeders;

use App\Models\Quiz;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Demo accounts, a class and quizzes. Never runs in production because the passwords are public.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command->error('Demo data is not seeded in production. Create an admin with: php artisan quizora:make-admin you@example.com');

            return;
        }

        $user = fn (string $email, array $attributes): User => User::query()->firstOrCreate(['email' => $email], $attributes);
        $user('admin@quizora.app', ['name' => 'Site Admin', 'password' => 'admin123', 'role' => User::ROLE_ADMIN]);
        $teacher = $user('teacher@quizora.app', ['name' => 'Sara Rahman', 'password' => 'teacher123', 'role' => User::ROLE_TEACHER, 'department' => 'Physics', 'institution' => 'Demo College']);
        $students = collect([
            ['student@quizora.app', 'Abir Hasan', '101'],
            ['nusrat@quizora.app', 'Nusrat Jahan', '102'],
            ['tanvir@quizora.app', 'Tanvir Ahmed', '103'],
        ])->map(fn (array $s): User => $user($s[0], ['name' => $s[1], 'password' => 'student123', 'role' => User::ROLE_STUDENT, 'roll_no' => $s[2]]));

        $class = SchoolClass::query()->firstOrCreate(['join_code' => 'DEMO42'], [
            'teacher_id' => $teacher->id, 'name' => 'HSC Physics — Batch A', 'subject' => 'Physics', 'color' => 'violet',
        ]);
        $class->students()->syncWithoutDetaching($students->pluck('id')->all());
        if ($class->quizzes()->exists()) {
            return;
        }

        $this->quiz($class, [
            'title' => 'Chapter 3 — Laws of Motion', 'description' => 'Answer every question. You have 15 minutes.', 'status' => 'published',
            'time_limit_minutes' => 15, 'start_time' => now()->subMinutes(30), 'end_time' => now()->addDay(), 'shuffle_options' => true,
            'max_attempts' => 2, 'negative_marking' => 0.25, 'live_notified' => true,
        ], [
            ['type' => 'mcq', 'text' => 'What is the SI unit of force?', 'options' => ['Joule', '*Newton', 'Watt', 'Pascal']],
            ['type' => 'truefalse', 'text' => 'An object at rest stays at rest unless acted on by a force.', 'options' => ['*True', 'False']],
            ['type' => 'multi', 'text' => 'Which of these are vector quantities?', 'options' => ['*Velocity', 'Mass', '*Force', 'Time']],
            ['type' => 'short', 'text' => 'Name the law: "Every action has an equal and opposite reaction."', 'model' => "Newton's third law|newtons third law|third law"],
            ['type' => 'short', 'text' => 'In one sentence, explain why a passenger jerks forward when a bus suddenly stops.', 'points' => 2],
        ]);
        $this->quiz($class, [
            'title' => 'Chapter 4 — Work & Energy', 'description' => 'Scheduled quiz.', 'status' => 'published',
            'time_limit_minutes' => 20, 'start_time' => now()->addHours(2), 'end_time' => now()->addHours(3), 'show_results' => 'after_deadline',
        ], [
            ['type' => 'mcq', 'text' => 'The unit of work is…', 'options' => ['*Joule', 'Newton', 'Watt']],
            ['type' => 'mcq', 'text' => 'Power is the rate of doing…', 'options' => ['Force', '*Work', 'Motion']],
        ]);
        $this->quiz($class, ['title' => 'Chapter 5 — Gravitation (draft)', 'status' => 'draft'], [
            ['type' => 'mcq', 'text' => 'Who formulated the law of universal gravitation?', 'options' => ['Einstein', '*Newton', 'Galileo']],
        ]);

        $class->announcements()->create(['teacher_id' => $teacher->id, 'title' => 'Welcome to the class', 'body' => 'Quizzes open on schedule — keep notifications on.']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array<string, mixed>>  $questions  options starting with * are correct
     */
    private function quiz(SchoolClass $class, array $attributes, array $questions): void
    {
        $quiz = Quiz::query()->create([...$attributes, 'class_id' => $class->id, 'teacher_id' => $class->teacher_id]);
        foreach ($questions as $i => $q) {
            $question = $quiz->questions()->create([
                'type' => $q['type'], 'question_text' => $q['text'], 'points' => $q['points'] ?? 1, 'order_index' => $i + 1, 'model_answer' => $q['model'] ?? null,
            ]);
            foreach ($q['options'] ?? [] as $j => $option) {
                $question->options()->create(['option_text' => ltrim($option, '*'), 'is_correct' => str_starts_with($option, '*'), 'order_index' => $j]);
            }
        }
    }
}
