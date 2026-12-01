<?php

namespace App\Services\Ai\Questions;

use Illuminate\Support\Str;

/**
 * Stands in until an AI service is connected. It quotes the teacher's topic or slides in clearly marked
 * placeholder questions, so the whole upload, review and accept flow can be used and tested.
 */
class SampleQuestionGenerator implements QuestionGenerator
{
    public function generate(GenerationRequest $request): array
    {
        $lines = collect(explode("\n", $request->material !== '' ? $request->material : $request->topic))
            ->map(fn (string $line): string => trim($line))
            ->reject(fn (string $line): bool => $line === '' || preg_match('/^Slide \d+:$/', $line) === 1)
            ->values();

        $questions = [];
        for ($i = 0; $i < $request->count; $i++) {
            $type = $request->types[$i % count($request->types)];
            $about = Str::limit((string) $lines->get($i % max(1, $lines->count()), 'your topic'), 90);
            $questions[] = [
                'type' => $type,
                'question_text' => '[Sample '.($i + 1)."] A question about \"{$about}\" will appear here.",
                'options' => $this->options($type),
                'model_answer' => $type === 'short' ? 'sample answer' : null,
                'explanation' => 'Placeholder text, not written by an AI.',
            ];
        }

        return $questions;
    }

    public function isSample(): bool
    {
        return true;
    }

    /**
     * @return list<array{option_text: string, is_correct: bool}>
     */
    private function options(string $type): array
    {
        $option = fn (string $text, bool $correct): array => ['option_text' => $text, 'is_correct' => $correct];

        return match ($type) {
            'mcq' => [$option('Sample correct answer', true), $option('Sample wrong answer A', false), $option('Sample wrong answer B', false), $option('Sample wrong answer C', false)],
            'multi' => [$option('Sample correct answer A', true), $option('Sample correct answer B', true), $option('Sample wrong answer', false)],
            'truefalse' => [$option('True', true), $option('False', false)],
            default => [],
        };
    }
}
