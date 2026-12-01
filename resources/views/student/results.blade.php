@extends('layouts.app', ['title' => 'My results'])

@section('content')
<div class="page-head"><div><h1>My results</h1><p>Every quiz you've submitted, with your best scores and progress.</p></div></div>

<div class="grid grid-4 mb-3 stagger">
    <div class="card stat"><div><div class="stat-value">{{ $stats['submitted'] }}</div><div class="stat-label">Quizzes · {{ $stats['attempts_count'] }} attempts</div></div></div>
    <div class="card stat"><div><div class="stat-value">{{ $stats['avg'] }}%</div><div class="stat-label">Average (best per quiz)</div></div></div>
    <div class="card stat"><div><div class="stat-value">{{ $stats['passed'] }}/{{ $stats['graded'] }}</div><div class="stat-label">Passed</div></div></div>
    <div class="card stat"><div><div class="stat-value">{{ $stats['pending'] }}</div><div class="stat-label">Awaiting results</div></div></div>
</div>

@if (count($stats['chart']) > 1)
<div class="card mb-3">
    <div class="card-head"><h3><i class="ri-line-chart-line"></i> Score trend</h3><span class="small muted">Last {{ count($stats['chart']) }} graded attempts</span></div>
    <div class="chart-box"><canvas id="trend"></canvas></div>
</div>
@include('partials.line-chart', ['id' => 'trend', 'data' => $stats['chart']])
@endif

<div class="card flush">
    @if ($stats['attempts']->isEmpty())
        <div class="empty"><div class="ei"><i class="ri-bar-chart-box-line"></i></div><h3>No results yet</h3><p>Finish a quiz and your results will show up here.</p><a class="btn btn-primary" href="{{ route('student.quizzes') }}">Find a quiz</a></div>
    @else
    <div class="table-wrap"><table class="table responsive">
        <thead><tr><th>Quiz</th><th>Score</th><th>Result</th><th>Submitted</th><th></th></tr></thead>
        <tbody>
        @foreach ($stats['attempts'] as $attempt)
            @php($passed = $attempt->percent() >= $attempt->quiz->pass_percent)
            <tr>
                <td class="main-cell"><b style="display:block">{{ $attempt->quiz->title }}</b><span class="tiny muted">{{ $attempt->quiz->schoolClass->name }} · attempt {{ $attempt->attempt_number }}</span></td>
                <td data-label="Score">@if ($attempt->visible)<div class="row" style="gap:.6rem;min-width:150px"><div class="progress grow {{ H::tone($attempt->percent()) }}"><span style="width:{{ $attempt->percent() }}%"></span></div><b>{{ $attempt->percent() }}%</b></div>@else<span class="muted">—</span>@endif</td>
                <td data-label="Result">
                    @if (! $attempt->visible)<span class="pill"><i class="ri-{{ $attempt->needs_grading ? 'quill-pen' : 'eye-off' }}-line"></i> {{ $attempt->needs_grading ? 'Being graded' : 'Not released' }}</span>
                    @else<span class="pill pill-{{ $passed ? 'good' : 'bad' }}">{{ H::score($attempt->score) }}/{{ H::score($attempt->max_score) }} · {{ $passed ? 'Pass' : 'Fail' }}</span>@endif
                    @if ($attempt->is_late)<span class="pill pill-late">Late</span>@endif
                </td>
                <td data-label="Submitted" class="small">{{ H::date($attempt->submitted_at) }}</td>
                <td data-label=""><a class="btn btn-ghost btn-sm" href="{{ route('student.attempts.show', $attempt->id) }}">Review <i class="ri-arrow-right-line"></i></a></td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
</div>
@endsection
