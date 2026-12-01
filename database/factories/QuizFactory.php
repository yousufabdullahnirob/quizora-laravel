<?php

namespace Database\Factories;

use App\Models\Quiz;
use App\Models\SchoolClass;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Quiz>
 */
class QuizFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'class_id' => SchoolClass::factory(),
            'teacher_id' => fn (array $attributes): int => SchoolClass::query()->findOrFail($attributes['class_id'])->teacher_id,
            'title' => fake()->sentence(3),
            'time_limit_minutes' => 30,
            'status' => 'published',
        ];
    }

    public function draft(): static
    {
        return $this->state(['status' => 'draft']);
    }
}
