<?php

namespace App\Services\Ai\Questions;

use App\Exceptions\Ai\GenerationFailed;
use App\Models\Question;
use App\Models\Quiz;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Asks the generator for questions, drops any that could not be graded, and saves the rest as suggestions.
 */
class QuestionDrafter
{
    public function __construct(public QuestionGenerator $generator) {}

    /**
     * @return int how many suggestions were added
     *
     * @throws GenerationFailed
     */
    public function draft(Quiz $quiz, GenerationRequest $request, float $points, string $source): int
    {
        $valid = [];
        foreach ($this->generator->generate($request) as $candidate) {
            $question = $this->clean($candidate, $request->types);
            if ($question !== null && count($valid) < $request->count) {
                $valid[] = $question;
            }
        }
        if ($valid === []) {
            throw new GenerationFailed('No usable questions came back. Try again, or give a more detailed topic.');
        }

        DB::transaction(function () use ($quiz, $valid, $points, $source): void {
            foreach ($valid as $question) {
                $quiz->suggestions()->create([
                    ...$question,
                    'points' => $points,
                    'source' => mb_substr($source, 0, 200),
                    'is_sample' => $this->generator->isSample(),
                ]);
            }
        });

        return count($valid);
    }

    /**
     * @param  list<string>  $types
     * @return array{type: string, question_text: string, options: list<array{option_text: string, is_correct: bool}>, model_answer: ?string, explanation: ?string}|null
     */
    private function clean(mixed $candidate, array $types): ?array
    {
        $validator = Validator::make(is_array($candidate) ? $candidate : [], [
            'type' => ['required', Rule::in(array_intersect($types, array_keys(Question::TYPES)))],
            'question_text' => ['required', 'string', 'max:5000'],
            'options' => ['array', 'max:8'],
            'options.*.option_text' => ['required', 'string', 'max:500'],
            'options.*.is_correct' => ['required', 'boolean'],
            'model_answer' => ['nullable', 'string', 'max:1000'],
            'explanation' => ['nullable', 'string', 'max:2000'],
        ]);
        if ($validator->fails()) {
            return null;
        }
        $data = $validator->validated();
        $type = $data['type'];
        $options = $type === 'short' ? [] : array_values(array_map(
            fn (array $o): array => ['option_text' => trim($o['option_text']), 'is_correct' => (bool) $o['is_correct']],
            $data['options'] ?? [],
        ));
        $correct = count(array_filter($options, fn (array $o): bool => $o['is_correct']));
        $gradable = match ($type) {
            'mcq' => count($options) >= 2 && $correct === 1,
            'multi' => count($options) >= 2 && $correct >= 1,
            'truefalse' => array_column($options, 'option_text') === ['True', 'False'] && $correct === 1,
            default => true,
        };

        return $gradable ? [
            'type' => $type,
            'question_text' => trim($data['question_text']),
            'options' => $options,
            'model_answer' => $type === 'short' ? ($data['model_answer'] ?? null) : null,
            'explanation' => $data['explanation'] ?? null,
        ] : null;
    }
}
