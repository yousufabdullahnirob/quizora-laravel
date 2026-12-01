<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'attempt_id', 'question_id', 'selected_options', 'answer_text', 'flagged', 'is_correct', 'points_awarded',
    'feedback', 'graded_by', 'graded_at',
])]
class Answer extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'flagged' => 'boolean',
            'is_correct' => 'boolean',
            'points_awarded' => 'float',
            'graded_at' => 'datetime',
        ];
    }

    /**
     * @return list<int>
     */
    public function selectedIds(): array
    {
        return array_values(array_filter(array_map('intval', explode(',', (string) $this->selected_options))));
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
