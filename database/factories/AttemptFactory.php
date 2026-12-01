<?php

namespace Database\Factories;

use App\Models\Attempt;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Attempt>
 */
class AttemptFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'quiz_id' => Quiz::factory(),
            'student_id' => User::factory(),
            'attempt_number' => 1,
            'started_at' => now(),
            'deadline_at' => now()->addMinutes(30),
        ];
    }

    public function submitted(float $score = 1, float $max = 1): static
    {
        return $this->state(['status' => 'submitted', 'submitted_at' => now(), 'score' => $score, 'max_score' => $max]);
    }
}
