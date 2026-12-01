<?php

namespace App\Services\Ai\Questions;

use App\Exceptions\Ai\GenerationFailed;

/**
 * Writes quiz questions. Each AI service Quizora can use is one implementation of this.
 */
interface QuestionGenerator
{
    /**
     * The result is treated as untrusted: QuestionDrafter checks every question before a teacher sees it.
     * For "mcq" exactly one option is correct, for "multi" at least one, "truefalse" has the options True and False,
     * and "short" has no options but may carry a model answer.
     *
     * @return list<array{type: string, question_text: string, options?: list<array{option_text: string, is_correct: bool}>, model_answer?: ?string, explanation?: ?string}>
     *
     * @throws GenerationFailed with a message that can be shown to the teacher
     */
    public function generate(GenerationRequest $request): array;

    /**
     * True when the questions are placeholders and not written by an AI.
     */
    public function isSample(): bool;
}
