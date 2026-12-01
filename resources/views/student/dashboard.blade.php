@extends('layouts.app', ['title' => 'Dashboard'])

@section('content')
@php($greeting = now()->hour < 12 ? 'Good morning' : (now()->hour < 17 ? 'Good afternoon' : 'Good evening'))

<section class="hero mb-3">
    <div class="row-between" style="align-items:center">
        <div style="max-width:560px">
            <div class="small" style="opacity:.85;font-weight:700">{{ H::day(now()) }}</div>
            <h1>{{ $greeting }}, {{ strtok($user->name, ' ') }}</h1>
            @if ($todo->isNotEmpty())
                <p>You have <b>{{ $todo->count() }}</b> {{ Str::plural('quiz', $todo->count()) }} to do{{ $missed ? ' · '.$missed.' missed' : '' }}.</p>
            @elseif ($next)
                <p>Next up: <b>{{ $next->title }}</b> ({{ $next->schoolClass->name }})</p>
            @elseif ($hasClasses)
                <p>You are all caught up. New quizzes from your classes will show up here.</p>
            @else
                <p>No quizzes waiting. Join a class with a code to get started.</p>
            @endif
        </div>
        @if ($next)
            <div>
                <div class="small mb-1" style="opacity:.85;font-weight:700">Next quiz starts in</div>
                <div class="countdown" data-countdown="{{ H::iso($next->start_time) }}">
                    <div class="cd"><b data-d>0</b><small>days</small></div><div class="cd"><b data-h>0</b><small>hrs</small></div><div class="cd"><b data-m>0</b><small>min</small></div><div class="cd"><b data-s>0</b><small>sec</small></div>
                </div>
            </div>
        @elseif (! $hasClasses)
            <a class="btn btn-white" href="{{ route('student.classes') }}"><i class="ri-key-2-line"></i> Join a class</a>
        @endif
    </div>
</section>

<div class="grid grid-4 mb-3 stagger">
    <div class="card stat"><div><div class="stat-value">{{ $stats['submitted'] }}</div><div class="stat-label">Quizzes done</div></div></div>
    <div class="card stat"><div><div class="stat-value">{{ $stats['avg'] }}%</div><div class="stat-label">Average score</div></div></div>
    <div class="card stat"><div><div class="stat-value">{{ $stats['best'] }}%</div><div class="stat-label">Best score</div></div></div>
    <div class="card stat"><div><div class="stat-value">{{ collect($stats['badges'])->where('earned', true)->count() }}/{{ count($stats['badges']) }}</div><div class="stat-label">Badges earned</div></div></div>
</div>

<div class="card-head"><h2 class="mb-0"><i class="ri-fire-line" style="color:var(--warning)"></i> To do</h2><a class="small bold" href="{{ route('student.quizzes') }}">All quizzes</a></div>
@if ($todo->isEmpty())
    <div class="card mb-3"><div class="empty" style="padding:1.5rem"><div class="ei"><i class="ri-cup-line"></i></div><h3>All clear!</h3><p class="mb-0">No open quizzes right now.</p></div></div>
@else
    <div class="grid grid-auto mb-3 stagger">@foreach ($todo as $quiz) @include('student.quizzes.card') @endforeach</div>
@endif

<div class="grid grid-2 mb-3" style="align-items:start">
    <div class="card">
        <div class="card-head"><h3><i class="ri-line-chart-line"></i> My progress</h3><a class="small bold" href="{{ route('student.results') }}">Details</a></div>
        @if ($stats['chart'])
            <div class="chart-box"><canvas id="progress"></canvas></div>
            @include('partials.line-chart', ['id' => 'progress', 'data' => $stats['chart']])
        @else
            <div class="empty"><div class="ei"><i class="ri-line-chart-line"></i></div><h3>No scores yet</h3><p>Your progress chart appears after your first graded quiz.</p></div>
        @endif
    </div>
    <div class="stack">
        <div class="card">
            <div class="card-head"><h3><i class="ri-calendar-event-line"></i> Upcoming</h3>@if (Route::has('schedule'))<a class="small bold" href="{{ route('schedule') }}">Schedule</a>@endif</div>
            @if ($upcoming->isEmpty())<p class="muted small mb-0">Nothing scheduled.</p>@endif
            <div class="list">
                @foreach ($upcoming as $quiz)
                    <a class="list-item c-{{ $quiz->schoolClass->color }}" href="{{ route('student.quizzes.show', $quiz->id) }}">
                        <span class="li-icon"><i class="ri-calendar-schedule-line"></i></span>
                        <span class="grow"><span class="li-title truncate" style="display:block">{{ $quiz->title }}</span><span class="li-sub">{{ $quiz->schoolClass->name }} · {{ H::date($quiz->start_time) }}</span></span>
                        <span class="pill pill-upcoming" data-countdown-text="{{ H::iso($quiz->start_time) }}"></span>
                    </a>
                @endforeach
            </div>
        </div>
        <div class="card">
            <div class="card-head"><h3><i class="ri-megaphone-line"></i> Announcements</h3></div>
            @if ($announcements->isEmpty())<p class="muted small mb-0">No announcements.</p>@endif
            <div class="list">
                @foreach ($announcements as $announcement)
                    <a class="list-item c-{{ $announcement->schoolClass->color }}" href="{{ route('student.classes.show', $announcement->class_id) }}" style="align-items:flex-start">
                        <span class="li-icon"><i class="ri-megaphone-line"></i></span>
                        <span class="grow"><span class="li-title" style="display:block">{{ $announcement->title }}</span><span class="li-sub">{{ $announcement->schoolClass->name }} · {{ H::ago($announcement->created_at) }}</span></span>
                    </a>
                @endforeach
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-head"><h3><i class="ri-history-line"></i> Recent results</h3><a class="small bold" href="{{ route('student.results') }}">All results</a></div>
    @if ($recent->isEmpty())<p class="muted small mb-0">No results yet.</p>@endif
    <div class="list">
        @foreach ($recent as $attempt)
            @php($passed = $attempt->percent() >= $attempt->quiz->pass_percent)
            <a class="list-item" href="{{ route('student.attempts.show', $attempt->id) }}">
                <div class="ring-score sm {{ H::tone($attempt->percent()) }}" style="--p:{{ $attempt->percent() }}"><div><div class="v">{{ $attempt->percent() }}</div></div></div>
                <span class="grow"><span class="li-title truncate" style="display:block">{{ $attempt->quiz->title }}</span><span class="li-sub">{{ $attempt->quiz->schoolClass->name }} · {{ H::score($attempt->score) }}/{{ H::score($attempt->max_score) }} · {{ H::ago($attempt->submitted_at) }}</span></span>
                <span class="pill pill-{{ $passed ? 'good' : 'bad' }}">{{ $passed ? 'Passed' : 'Failed' }}</span>
            </a>
        @endforeach
    </div>
</div>
@endsection
