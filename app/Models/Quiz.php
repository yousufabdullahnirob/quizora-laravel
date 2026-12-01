<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\QuizFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

#[Fillable([
    'class_id', 'teacher_id', 'title', 'description', 'time_limit_minutes', 'start_time', 'end_time', 'allow_late',
    'shuffle_questions', 'shuffle_options', 'max_attempts', 'negative_marking', 'pass_percent', 'show_results',
    'results_published', 'results_notified', 'status', 'live_notified', 'reminder_60_sent', 'reminder_10_sent',
    'deadline_reminder_sent',
])]
class Quiz extends Model
{
    /** @use HasFactory<QuizFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'allow_late' => false,
        'shuffle_questions' => false,
        'shuffle_options' => false,
        'max_attempts' => 1,
        'negative_marking' => 0,
        'pass_percent' => 40,
        'show_results' => 'immediately',
        'results_published' => false,
        'status' => 'draft',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'time_limit_minutes' => 'integer',
            'start_time' => 'datetime',
            'end_time' => 'datetime',
            'allow_late' => 'boolean',
            'shuffle_questions' => 'boolean',
            'shuffle_options' => 'boolean',
            'max_attempts' => 'integer',
            'negative_marking' => 'float',
            'pass_percent' => 'integer',
            'results_published' => 'boolean',
            'results_notified' => 'boolean',
            'live_notified' => 'boolean',
            'reminder_60_sent' => 'boolean',
            'reminder_10_sent' => 'boolean',
            'deadline_reminder_sent' => 'boolean',
        ];
    }

    /**
     * Where the quiz is in its life: draft, upcoming, live, late, ended or closed.
     *
     * @return array{key: string, label: string, open: bool}
     */
    public function state(?CarbonInterface $now = null): array
    {
        $now ??= now();
        if ($this->status === 'draft') {
            return ['key' => 'draft', 'label' => 'Draft', 'open' => false];
        }
        if ($this->status === 'closed') {
            return ['key' => 'closed', 'label' => 'Closed', 'open' => false];
        }
        if ($this->start_time && $now->lt($this->start_time)) {
            return ['key' => 'upcoming', 'label' => 'Opens '.$this->start_time->format('j M Y, g:i a'), 'open' => false];
        }
        if ($this->end_time && $now->gt($this->end_time)) {
            return $this->allow_late
                ? ['key' => 'late', 'label' => 'Deadline passed — late submissions allowed', 'open' => true]
                : ['key' => 'ended', 'label' => 'Deadline passed', 'open' => false];
        }

        return ['key' => 'live', 'label' => $this->end_time ? 'Live · until '.$this->end_time->format('j M Y, g:i a') : 'Live now', 'open' => true];
    }

    /**
     * Latest moment anyone can still be answering: the deadline plus the time limit for timed quizzes.
     */
    public function resultsReleaseAt(): ?CarbonInterface
    {
        return $this->end_time?->copy()->addMinutes($this->time_limit_minutes ?? 0);
    }

    public function resultsVisible(?CarbonInterface $now = null): bool
    {
        if ($this->show_results === 'immediately') {
            return true;
        }
        if ($this->show_results === 'manual') {
            return $this->results_published;
        }
        if ($this->results_published || $this->status === 'closed') {
            return true;
        }
        $releaseAt = $this->resultsReleaseAt();

        return $releaseAt === null || ($now ?? now())->gt($releaseAt);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class)->orderBy('order_index')->orderBy('id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(Attempt::class);
    }

    public function suggestions(): HasMany
    {
        return $this->hasMany(QuestionSuggestion::class)->orderBy('id');
    }

    /**
     * Appends a question and its options to the end of the quiz.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<array{option_text: string, is_correct: bool}>  $options
     */
    public function addQuestion(array $attributes, array $options): Question
    {
        return DB::transaction(function () use ($attributes, $options): Question {
            $question = $this->questions()->create([...$attributes, 'order_index' => (int) $this->questions()->max('order_index') + 1]);
            foreach ($options as $i => $option) {
                $question->options()->create([...$option, 'order_index' => $i]);
            }

            return $question;
        });
    }
}
