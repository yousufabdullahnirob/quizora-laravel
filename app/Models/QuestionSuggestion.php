<?php

namespace App\Models;

use Database\Factories\QuestionSuggestionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A question offered to a teacher. It is not part of the quiz until the teacher accepts it.
 */
#[Fillable(['quiz_id', 'type', 'question_text', 'points', 'options', 'model_answer', 'explanation', 'source', 'is_sample'])]
class QuestionSuggestion extends Model
{
    /** @use HasFactory<QuestionSuggestionFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['points' => 'float', 'options' => 'array', 'is_sample' => 'boolean'];
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }
}
