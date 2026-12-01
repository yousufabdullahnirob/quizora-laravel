<?php

namespace App\Services;

use App\Models\Quiz;

/**
 * Bulk import of questions from plain text. Format:
 *
 *   1. Question text            (blank line between questions)
 *   a) option
 *   *b) correct option          (* marks correct; several * = multiple answers)
 *   = short answer|alternative  (a line starting with "=" makes it a short-answer question)
 *   Answer: True                (makes it a True/False question)
 */
class QuestionImporter
{
    /**
     * @return array{added: int, skipped: list<int>}
     */
    public function import(Quiz $quiz, string $text, float $points): array
    {
        $blocks = array_values(array_filter(array_map('trim', preg_split('/\n\s*\n/', str_replace("\r", '', $text)) ?: [])));
        $order = (int) $quiz->questions()->max('order_index');
        $added = 0;
        $skipped = [];

        foreach ($blocks as $index => $block) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", $block)), fn (string $l): bool => $l !== ''));
            $title = (string) preg_replace(['/^(q(uestion)?\s*)?\d+[.)]\s*/i', '/^q[:.]\s*/i'], '', (string) array_shift($lines));
            $type = 'mcq';
            $model = null;
            $options = [];

            foreach ($lines as $line) {
                if (preg_match('/^ans(?:wer)?\s*[:=-]\s*(true|false|t|f)$/i', $line, $m)) {
                    $type = 'truefalse';
                    $isTrue = strtolower($m[1][0]) === 't';
                    $options = [['option_text' => 'True', 'is_correct' => $isTrue], ['option_text' => 'False', 'is_correct' => ! $isTrue]];

                    continue;
                }
                if (str_starts_with($line, '=')) {
                    $type = 'short';
                    $model = trim(substr($line, 1)) ?: null;

                    continue;
                }
                if (preg_match('/^(\*)?\s*(?:[a-h]|\d)[.)]\s*(.+)$/iu', $line, $m) || preg_match('/^(\*)?\s*-\s*(.+)$/u', $line, $m)) {
                    $options[] = ['option_text' => mb_substr(trim($m[2]), 0, 500), 'is_correct' => $m[1] === '*'];
                }
            }

            $correct = count(array_filter($options, fn (array $o): bool => $o['is_correct']));
            if ($type === 'mcq' && $correct > 1) {
                $type = 'multi';
            }
            if ($title === '' || (in_array($type, ['mcq', 'multi'], true) && (count($options) < 2 || ! $correct))) {
                $skipped[] = $index + 1;

                continue;
            }

            $question = $quiz->questions()->create([
                'type' => $type,
                'question_text' => mb_substr($title, 0, 5000),
                'points' => $points,
                'order_index' => ++$order,
                'model_answer' => $type === 'short' ? $model : null,
            ]);
            if ($type !== 'short') {
                foreach ($options as $i => $option) {
                    $question->options()->create([...$option, 'order_index' => $i]);
                }
            }
            $added++;
        }

        return ['added' => $added, 'skipped' => $skipped];
    }
}
