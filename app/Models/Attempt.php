<?php

namespace App\Models;

use App\Services\ServerUptime;
use Database\Factories\AttemptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'quiz_id', 'student_id', 'attempt_number', 'question_order', 'option_order', 'started_at', 'deadline_at',
    'submitted_at', 'score', 'max_score', 'needs_grading', 'status', 'cancel_reason', 'cancelled_at', 'exam_token',
    'is_late', 'auto_submitted', 'tab_switches', 'last_seen_at',
    'retake_requested_at', 'retake_until',
])]
class Attempt extends Model
{
    /** @use HasFactory<AttemptFactory> */
    use HasFactory;

    /** Why an exam was cancelled (stored in `cancel_reason`). */
    public const CANCEL_REASONS = [
        'tab_hidden' => 'Left the exam screen: switched tab or app, minimised the browser, or the screen turned off',
        'focus_lost' => 'Left the exam screen: another window, app, call or panel opened over the exam',
        'fullscreen_exit' => 'Exited full-screen mode during the exam',
        'page_left' => 'Closed, refreshed or navigated away from the exam page',
        'reopened' => 'Opened the exam again (refresh, reopen, another tab or another device)',
        'other_page' => 'Opened another page of the portal during the exam',
        'connection_lost' => 'Lost the internet connection during the exam (mobile data or Wi-Fi off, or no network)',
        'screenshot' => 'Tried to take a screenshot or print the exam',
    ];

    public $timestamps = false;

    public static function reasonText(?string $code): string
    {
        return self::CANCEL_REASONS[$code] ?? 'Left the exam';
    }

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'in_progress',
        'needs_grading' => false,
        'is_late' => false,
        'auto_submitted' => false,
        'tab_switches' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'question_order' => 'array',
            'option_order' => 'array',
            'started_at' => 'datetime',
            'deadline_at' => 'datetime',
            'submitted_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'retake_requested_at' => 'datetime',
            'retake_until' => 'datetime',
            'score' => 'float',
            'max_score' => 'float',
            'needs_grading' => 'boolean',
            'is_late' => 'boolean',
            'auto_submitted' => 'boolean',
            'attempt_number' => 'integer',
            'tab_switches' => 'integer',
        ];
    }

    /**
     * Whether the timer (plus an optional grace period) has run out.
     */
    public function isExpired(int $graceSeconds = 0): bool
    {
        return $this->deadline_at !== null && $this->deadline_at->copy()->addSeconds($graceSeconds)->lte(now());
    }

    /**
     * Whether the exam page went silent while the exam was still running.
     */
    public function connectionLost(): bool
    {
        $uptime = app(ServerUptime::class);
        if ($this->status !== 'in_progress' || ! $this->last_seen_at || $uptime->isDown()) {
            return false;
        }
        // Silence while our own server was down does not count.
        $recovered = $uptime->recoveredAt();
        $since = $recovered && $recovered->gt($this->last_seen_at) ? $recovered : $this->last_seen_at;
        $until = $this->deadline_at && $this->deadline_at->lt(now()) ? $this->deadline_at : now();

        return $since->lt($until->copy()->subSeconds((int) config('quizora.connection_timeout_seconds')));
    }

    /**
     * Records that the exam page has just reached the server.
     */
    public function markSeen(): void
    {
        self::query()->whereKey($this->id)->where('status', 'in_progress')->update(['last_seen_at' => now()]);
    }

    /**
     * Attempts for which a new exam can still be allowed (the query form of canBeGrantedRetake).
     *
     * @param  Builder<Attempt>  $query
     */
    #[Scope]
    protected function awaitingRetake(Builder $query): void
    {
        $query->where('status', 'cancelled')->where('cancel_reason', 'connection_lost')->whereNull('retake_until');
    }

    /**
     * A new exam can be allowed once, and only after a connection problem.
     */
    public function canBeGrantedRetake(): bool
    {
        return $this->status === 'cancelled' && $this->cancel_reason === 'connection_lost' && $this->retake_until === null;
    }

    public function hasOpenRetake(): bool
    {
        return $this->status === 'cancelled' && (bool) $this->retake_until?->isFuture()
            && ! self::query()->where('quiz_id', $this->quiz_id)->where('student_id', $this->student_id)
                ->where('attempt_number', '>', $this->attempt_number)->exists();
    }

    public function percent(): int
    {
        return $this->max_score ? (int) round($this->score / $this->max_score * 100) : 0;
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(Answer::class);
    }
}
