<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Services\Ai\Results\ResultsAnalyst;
use App\Services\Ai\Results\ResultsConversation;
use App\Services\GradingService;
use App\Services\QuizReport;
use App\Support\H;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResultController extends Controller
{
    public function __construct(public QuizReport $report) {}

    public function show(Request $request, ResultsConversation $conversation, ResultsAnalyst $analyst, int $quiz): View
    {
        $quiz = $request->user()->quizzes()->with('schoolClass')->findOrFail($quiz);
        $tab = in_array($request->query('tab'), ['submitted', 'missing', 'late', 'questions', 'ask'], true) ? $request->query('tab') : 'submitted';

        return view('teacher.quizzes.results', [
            'quiz' => $quiz,
            'tab' => $tab,
            'awaiting' => $quiz->attempts()->awaitingRetake()->with('student')->get(),
            ...$this->report->results($quiz),
            'analysis' => $tab === 'questions' ? $this->report->questionAnalysis($quiz) : collect(),
            'chat' => $tab === 'ask' ? $conversation->entries($quiz->id) : [],
            'chatRunningSince' => $tab === 'ask' ? $conversation->runningSince($quiz->id) : null,
            'analystIsSample' => $tab === 'ask' && $analyst->isSample(),
        ]);
    }

    /**
     * One button for a class-wide connection failure: a new exam for everyone it cancelled.
     */
    public function retakeAll(Request $request, GradingService $grading, int $quiz): RedirectResponse
    {
        $quiz = $request->user()->quizzes()->findOrFail($quiz);
        $back = redirect()->route('teacher.quizzes.results', $quiz->id);
        if ($quiz->status !== 'published') {
            return $back->with('error', 'Reopen the quiz first, then allow the new exams.');
        }
        $count = $grading->grantRetakeToAll($quiz);

        return $count
            ? $back->with('success', $count.' '.Str::plural('student', $count).' can now take the exam again.')
            : $back->with('info', 'No exam is waiting for a new chance.');
    }

    public function export(Request $request, int $quiz): StreamedResponse
    {
        $quiz = $request->user()->quizzes()->findOrFail($quiz);
        $data = $this->report->results($quiz);
        $rows = [['Name', 'Email', 'Roll', 'Status', 'Attempts', 'Best score', 'Max score', 'Best %', 'Passed', 'Last submitted', 'Late', 'Cancelled attempt reason']];
        $reason = fn (?Attempt $a): string => $a ? Attempt::reasonText($a->cancel_reason) : '';

        foreach ($data['submitted'] as $r) {
            $best = $r['best'];
            $rows[] = [
                $r['user']->name, $r['user']->email, $r['user']->roll_no,
                $r['needs_grading'] && ! $best ? 'Awaiting grading' : 'Submitted', $r['submitted_count'],
                $best ? H::score($best->score) : '', $best ? H::score($best->max_score) : '', $best?->percent() ?? '',
                $best ? ($best->percent() >= $quiz->pass_percent ? 'Yes' : 'No') : '', H::date($r['latest']?->submitted_at),
                $r['late'] ? 'Yes' : 'No', $reason($r['cancelled']),
            ];
        }
        foreach ($data['not_submitted'] as $r) {
            $rows[] = [$r['user']->name, $r['user']->email, $r['user']->roll_no, $r['cancelled'] ? 'Cancelled' : 'Not submitted', 0, '', '', '', '', '', '', $reason($r['cancelled'])];
        }

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                // A leading = + - @ would be run as a formula by spreadsheet apps.
                fputcsv($out, array_map(fn ($v): string => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : (string) $v, $row), ',', '"', '');
            }
            fclose($out);
        }, (Str::slug($quiz->title, '_') ?: 'quiz').'_results.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }
}
