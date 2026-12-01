@extends('layouts.app', ['title' => 'Results · '.$quiz->title])

@section('content')
<div class="breadcrumb"><a href="{{ route('teacher.quizzes') }}">Quizzes</a><i class="ri-arrow-right-s-line"></i><a href="{{ route('teacher.quizzes.questions', $quiz->id) }}">{{ $quiz->title }}</a><i class="ri-arrow-right-s-line"></i><span>Results</span></div>

<div class="page-head">
    <div>
        <div class="row wrap mb-1"><x-state-pill :state="$quiz->state()" /><span class="pill"><i class="ri-team-line"></i> {{ $quiz->schoolClass->name }}</span>
            @if ($quiz->resultsVisible())<span class="pill pill-good"><i class="ri-eye-line"></i> Visible to students</span>@else<span class="pill pill-warn"><i class="ri-eye-off-line"></i> Hidden from students</span>@endif</div>
        <h1>{{ $quiz->title }}</h1>
        <p>{{ $quiz->end_time ? 'Deadline '.H::date($quiz->end_time) : 'No deadline' }} · {{ $quiz->time_limit_minutes ? $quiz->time_limit_minutes.' min' : 'no time limit' }} · pass mark {{ $quiz->pass_percent }}%</p>
    </div>
    <div class="row wrap no-print">
        @if ($quiz->show_results !== 'immediately' && ! $quiz->results_published)
            <form method="post" action="{{ route('teacher.quizzes.publish-results', $quiz->id) }}" data-confirm="Release results now? Students will see their scores and the correct answers.">@csrf<button class="btn btn-primary"><i class="ri-megaphone-line"></i> Release results</button></form>
        @endif
        <a class="btn btn-ghost" href="{{ route('teacher.quizzes.export', $quiz->id) }}"><i class="ri-file-excel-2-line"></i> Export CSV</a>
        <button class="btn btn-ghost btn-icon" type="button" onclick="window.print()" title="Print"><i class="ri-printer-line"></i></button>
    </div>
</div>

@include('partials.retake-all', ['area' => 'teacher'])

<div class="grid results-top mb-3">
    <div class="card row" style="gap:1.5rem;flex-wrap:wrap;justify-content:center">
        <div class="ring-score {{ H::tone($summary['avg']) }}" style="--p:{{ $summary['avg'] }}"><div><div class="v">{{ $summary['avg'] }}%</div><div class="l">class average</div></div></div>
        <div class="stack-sm" style="min-width:170px">
            <div class="row-between"><span class="muted small">Submitted</span><b>{{ $summary['submitted'] }}/{{ $summary['members'] }}</b></div>
            <div class="row-between"><span class="muted small">Highest</span><b style="color:var(--success)">{{ $summary['high'] }}%</b></div>
            <div class="row-between"><span class="muted small">Lowest</span><b style="color:var(--danger)">{{ $summary['low'] }}%</b></div>
            <div class="row-between"><span class="muted small">Pass rate</span><b>{{ $summary['pass_rate'] }}%</b></div>
            <div class="row-between"><span class="muted small">To grade</span><b style="color:var(--warning)">{{ $summary['pending'] }}</b></div>
        </div>
    </div>
    <div class="card">
        <div class="card-head"><h3><i class="ri-bar-chart-grouped-line"></i> Score distribution</h3></div>
        <div class="chart-box" style="height:200px"><canvas id="distChart"></canvas></div>
    </div>
</div>
@include('partials.line-chart', [
    'id' => 'distChart', 'type' => 'bar', 'label' => 'Students', 'scale' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]],
    'data' => collect(['0–19%', '20–39%', '40–59%', '60–79%', '80–100%'])->map(fn ($label, $i) => ['label' => $label, 'value' => $buckets[$i]]),
])

<div class="tabs no-print">
    <a href="?tab=submitted" @class(['active' => $tab === 'submitted'])><i class="ri-checkbox-circle-line"></i> Submitted <span class="n">{{ $submitted->count() }}</span></a>
    <a href="?tab=missing" @class(['active' => $tab === 'missing'])><i class="ri-time-line"></i> Not submitted <span class="n">{{ $not_submitted->count() }}</span></a>
    <a href="?tab=late" @class(['active' => $tab === 'late'])><i class="ri-alarm-warning-line"></i> Late <span class="n">{{ $late->count() }}</span></a>
    <a href="?tab=questions" @class(['active' => $tab === 'questions'])><i class="ri-pie-chart-line"></i> Question analysis</a>
    <a href="?tab=ask#ask" @class(['active' => $tab === 'ask'])><i class="ri-question-answer-line"></i> Ask</a>
</div>

@if ($tab === 'submitted' || $tab === 'late')
    @php($rows = $tab === 'late' ? $late : $submitted)
    <div class="card flush">
        @if ($rows->isEmpty())
            <div class="empty"><div class="ei"><i class="ri-inbox-line"></i></div><h3>{{ $tab === 'late' ? 'No late submissions' : 'No submissions yet' }}</h3></div>
        @else
        <div class="table-wrap"><table class="table responsive">
            <thead><tr><th>#</th><th>Student</th><th>Best score</th><th>Attempts</th><th>Submitted</th><th>Flags</th><th></th></tr></thead>
            <tbody>
            @foreach ($rows as $r)
                @php($best = $r['best'])
                <tr>
                    <td data-label="Rank"><span class="rank-num">{{ $loop->iteration }}</span></td>
                    <td class="main-cell"><div class="row"><x-avatar :user="$r['user']" size="sm" /><span><b style="display:block">{{ $r['user']->name }}</b><span class="tiny muted">{{ $r['user']->roll_no ? 'Roll '.$r['user']->roll_no : $r['user']->email }}</span></span></div></td>
                    <td data-label="Best score">@if ($best)<div class="row" style="gap:.5rem"><b>{{ H::score($best->score) }}/{{ H::score($best->max_score) }}</b><span class="pill pill-{{ H::tone($best->percent()) }}">{{ $best->percent() }}%</span></div>@else<span class="pill pill-warn">Awaiting grade</span>@endif</td>
                    <td data-label="Attempts">{{ $r['submitted_count'] }}</td>
                    <td data-label="Submitted" class="small">{{ H::date($r['latest']?->submitted_at) }}</td>
                    <td data-label="Flags"><div class="row wrap" style="gap:.3rem;justify-content:flex-end">
                        @if ($r['late'])<span class="pill pill-late">Late</span>@endif
                        @if ($r['cancelled'])<a class="pill pill-danger" href="{{ route('teacher.attempts.show', $r['cancelled']->id) }}" title="{{ \App\Models\Attempt::reasonText($r['cancelled']->cancel_reason) }}"><i class="ri-forbid-line"></i> Cancelled attempt</a>@endif
                        @if ($r['needs_grading'])<span class="pill pill-warn">To grade</span>@endif
                        @if ($best)<span class="pill pill-{{ $best->percent() >= $quiz->pass_percent ? 'good' : 'bad' }}">{{ $best->percent() >= $quiz->pass_percent ? 'Pass' : 'Fail' }}</span>@endif
                    </div></td>
                    <td data-label=""><a class="btn btn-ghost btn-sm" href="{{ route('teacher.attempts.show', ($r['latest'] ?? $r['first_attempt'])->id) }}">{{ $r['needs_grading'] ? 'Grade' : 'View' }} <i class="ri-arrow-right-line"></i></a></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        @endif
    </div>
@elseif ($tab === 'missing')
    <div class="card flush">
        @if ($not_submitted->isEmpty())
            <div class="empty"><div class="ei"><i class="ri-emotion-happy-line"></i></div><h3>Everyone has submitted</h3></div>
        @else
            <div class="list" style="padding:0 1.25rem">
                @foreach ($not_submitted as $r)
                    @php($showCancel = $r['cancelled'] && ! $r['in_progress'])
                    <a class="list-item" href="{{ $showCancel ? route('teacher.attempts.show', $r['cancelled']->id) : (Route::has('profile.show') ? route('profile.show', $r['user']->id) : '#') }}">
                        <x-avatar :user="$r['user']" size="sm" />
                        <span class="grow"><span class="li-title" style="display:block">{{ $r['user']->name }}</span><span class="li-sub">{{ $showCancel ? \App\Models\Attempt::reasonText($r['cancelled']->cancel_reason) : $r['user']->email }}</span></span>
                        @if ($r['in_progress'])<span class="pill pill-info"><i class="ri-loader-4-line"></i> In progress</span>
                        @elseif ($r['cancelled'])<span class="pill pill-danger"><i class="ri-forbid-line"></i> Cancelled</span>
                        @else<span class="pill pill-danger">Not started</span>@endif
                    </a>
                @endforeach
            </div>
        @endif
    </div>
@elseif ($tab === 'ask')
    @include('teacher.quizzes.results-ask')
@else
    @include('partials.question-analysis')
@endif
@endsection
