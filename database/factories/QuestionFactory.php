<?php

namespace Database\Factories;

use App\Models\Question;
use App\Models\Quiz;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Question>
 */
class QuestionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['quiz_id' => Quiz::factory(), 'type' => 'short', 'question_text' => fake()->sentence().'?', 'points' => 1];
    }

    /**
     * A multiple-choice question whose first option is correct.
     */
    public function mcq(): static
    {
        return $this->state(['type' => 'mcq'])->afterCreating(function (Question $question): void {
            foreach (['Right', 'Wrong', 'Also wrong'] as $i => $text) {
                $question->options()->create(['option_text' => $text, 'is_correct' => $i === 0, 'order_index' => $i]);
            }
        });
    }
}
