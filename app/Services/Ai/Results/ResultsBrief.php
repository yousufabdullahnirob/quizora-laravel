<?php

namespace App\Services\Ai\Results;

use App\Models\Attempt;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\User;
use App\Services\QuizReport;
use App\Support\H;
use Illuminate\Support\Str;

/**
 * A quiz's results written out as plain facts, built from the same QuizReport the results page shows,
 * so an answer can never use numbers the teacher would not see there.
 *
 * Students appear only as "Student 1", "Student 2"…: names, roll numbers and emails never leave Quizora.
 * hideNames() turns names in the teacher's words into these labels, and showNames() puts the names back
 * into the answer before the teacher reads it.
 */
final readonly class ResultsBrief
{
    /**
     * Longer classes are cut off, so one request stays a sensible size.
     */
    private const MAX_STUDENTS = 400;

    /**
     * @param  array<int, string>  $names  Real name by label number
     */
    public function __construct(
        public string $overview,
        public string $details,
        public array $names = [],
    ) {}

    public static function for(Quiz $quiz, QuizReport $report): self
    {
        $quiz->loadMissing('schoolClass');
        $results = $report->results($quiz);
        $summary = $results['summary'];
        $questions = $quiz->questions()->get();
        $takingNow = $results['not_submitted']->where('in_progress', true)->count();
        $cancelled = $results['not_submitted']->filter(fn (array $r): bool => $r['cancelled'] !== null && ! $r['in_progress'])->count();
        $graded = $results['submitted']->filter(fn (array $r): bool => $r['best'] !== null);
        $passed = $graded->filter(fn (array $r): bool => $r['best']->percent() >= $quiz->pass_percent)->count();

        $overview = collect([
            "Quiz: {$quiz->title}",
            "Class: {$quiz->schoolClass->name} ({$summary['members']} students)",
            'Quiz state: '.$quiz->state()['label'],
            'Deadline: '.($quiz->end_time ? H::date($quiz->end_time) : 'none'),
            'Time limit: '.($quiz->time_limit_minutes ? $quiz->time_limit_minutes.' minutes' : 'none'),
            "Pass mark: {$quiz->pass_percent}%",
            'Questions: '.$questions->count().', worth '.H::score($questions->sum('points')).' points in total',
            'Results visible to students: '.($quiz->resultsVisible() ? 'yes' : 'no'),
            '',
            "Submitted: {$summary['submitted']} of {$summary['members']} students",
            'Not submitted: '.$results['not_submitted']->count()." (taking it right now: {$takingNow}, exam cancelled: {$cancelled})",
            'Late submissions: '.$results['late']->count(),
            $graded->isEmpty()
                ? 'Scores: none yet'
                : "Scores (each student's best attempt): average {$summary['avg']}%, highest {$summary['high']}%, lowest {$summary['low']}%",
            $graded->isEmpty() ? null : "Passed: {$passed} of {$graded->count()} scored students ({$summary['pass_rate']}%)",
            "Waiting for the teacher to grade: {$summary['pending']}",
        ])->reject(fn (?string $line): bool => $line === null)->implode("\n");

        // Numbered by account, not by score, so a label keeps pointing at the same student as results come in.
        $users = $results['submitted']->concat($results['not_submitted'])->map(fn (array $r): User => $r['user'])->sortBy('id')->values();
        $labels = $users->mapWithKeys(fn (User $user, int $i): array => [$user->id => $i + 1]);

        return new self(
            $overview,
            self::details($quiz, $results, $report->questionAnalysis($quiz), fn (User $user): string => 'Student '.$labels[$user->id]),
            $users->mapWithKeys(fn (User $user): array => [$labels[$user->id] => $user->name])->all(),
        );
    }

    public function toText(): string
    {
        return $this->overview."\n\n".$this->details;
    }

    /**
     * Replaces students' full and first names in the teacher's text with their labels. A name shared by
     * several students becomes all of their labels ("Student 1 or Student 6"), so no name is ever sent as it is.
     */
    public function hideNames(string $text): string
    {
        $byName = [];
        $firstNames = [];
        foreach ($this->names as $number => $name) {
            $full = mb_strtolower(trim($name));
            $byName[$full][] = $number;
            $first = mb_strtolower(explode(' ', $full)[0]);
            if ($first !== $full && mb_strlen($first) >= 3) {
                $firstNames[$first][] = $number;
            }
        }
        foreach ($firstNames as $first => $numbers) {
            $byName[$first] ??= $numbers;
        }
        // Longest first, so "Rina Akter" is replaced before "Rina".
        uksort($byName, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        foreach ($byName as $name => $numbers) {
            $label = implode(' or ', array_map(fn (int $n): string => "Student {$n}", $numbers));
            $text = (string) preg_replace('/(?<![\p{L}\p{M}\p{N}])'.preg_quote((string) $name, '/').'(?![\p{L}\p{M}\p{N}])/iu', $label, $text);
        }

        return $text;
    }

    /**
     * Puts the real names back in place of "Student N" labels.
     */
    public function showNames(string $text): string
    {
        return (string) preg_replace_callback('/\bStudent\s*#?\s*(\d+)\b/i', fn (array $m): string => $this->names[(int) $m[1]] ?? $m[0], $text);
    }

    /**
     * @param  array<string, mixed>  $results
     * @param  iterable<array{question: Question, answered: int, correct_pct: ?int}>  $analysis
     * @param  callable(User): string  $who
     */
    private static function details(Quiz $quiz, array $results, iterable $analysis, callable $who): string
    {
        $lines = ['Students who submitted, best attempt first:'];
        foreach ($results['submitted']->take(self::MAX_STUDENTS) as $r) {
            $score = $r['best'] === null
                ? 'waiting for grading'
                : $r['best']->percent().'% ('.H::score($r['best']->score).' of '.H::score($r['best']->max_score).' points), '
                    .($r['best']->percent() >= $quiz->pass_percent ? 'passed' : 'failed');
            $lines[] = '- '.$who($r['user']).": {$score}"
                .($r['submitted_count'] > 1 ? ", {$r['submitted_count']} attempts" : '')
                .($r['late'] ? ', submitted late' : '')
                .($r['cancelled'] ? ', one attempt was cancelled: '.Attempt::reasonText($r['cancelled']->cancel_reason) : '');
        }
        if ($results['submitted']->isEmpty()) {
            $lines[] = '- nobody yet';
        }

        $lines[] = '';
        $lines[] = 'Students who have not submitted:';
        foreach ($results['not_submitted']->take(self::MAX_STUDENTS) as $r) {
            $lines[] = '- '.$who($r['user']).': '.match (true) {
                $r['in_progress'] => 'taking the exam right now',
                $r['cancelled'] !== null => 'exam cancelled: '.Attempt::reasonText($r['cancelled']->cancel_reason),
                default => 'has not started',
            };
        }
        if ($results['not_submitted']->isEmpty()) {
            $lines[] = '- nobody';
        }
        if ($results['submitted']->count() > self::MAX_STUDENTS || $results['not_submitted']->count() > self::MAX_STUDENTS) {
            $lines[] = '(Lists cut at '.self::MAX_STUDENTS.' students each; the counts above are complete.)';
        }

        $lines[] = '';
        $lines[] = 'Questions, with the share of submitted answers that were correct:';
        foreach ($analysis as $i => $row) {
            $lines[] = 'Q'.($i + 1).' ['.Question::TYPES[$row['question']->type].'] "'.Str::limit(preg_replace('/\s+/', ' ', $row['question']->question_text), 140).'": '
                .($row['correct_pct'] === null ? 'no answers yet' : "{$row['correct_pct']}% correct of {$row['answered']} answers");
        }

        return implode("\n", $lines);
    }
}
