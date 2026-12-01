<?php

namespace Database\Factories;

use App\Models\QuestionSuggestion;
use App\Models\Quiz;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuestionSuggestion>
 */
class QuestionSuggestionFactory extends Factory
{
    /**
     * A multiple-choice suggestion whose first option is correct.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'quiz_id' => Quiz::factory(),
            'type' => 'mcq',
            'question_text' => fake()->sentence().'?',
            'points' => 1,
            'options' => [['option_text' => 'Right', 'is_correct' => true], ['option_text' => 'Wrong', 'is_correct' => false]],
            'source' => 'Topic: '.fake()->word(),
        ];
    }
}
