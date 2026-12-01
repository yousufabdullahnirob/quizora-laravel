@extends('layouts.app', ['title' => 'Dashboard'])

@section('content')
@php($greeting = now()->hour < 12 ? 'Good morning' : (now()->hour < 17 ? 'Good afternoon' : 'Good evening'))

<section class="hero mb-3">
    <div class="row-between" style="align-items:flex-end">
        <div>
            <div class="small" style="opacity:.85;font-weight:700">{{ H::day(now()) }}</div>
            <h1>{{ $greeting }}, {{ strtok($user->name, ' ') }}</h1>
            <p>{{ $live->count() }} {{ Str::plural('quiz', $live->count()) }} live now · {{ $stats['pending'] }} {{ Str::plural('submission', $stats['pending']) }} waiting for grading · {{ $todayCount }} submitted today</p>
        </div>
        <div class="row wrap">
            <a class="btn btn-light" href="{{ route('teacher.classes') }}"><i class="ri-team-line"></i> New class</a>
            <a class="btn btn-white" href="{{ route('teacher.quizzes.create') }}"><i class="ri-add-line"></i> New quiz</a>
        </div>
    </div>
</section>

<div class="grid grid-4 mb-3 stagger">
    <div class="card stat"><div><div class="stat-value">{{ $stats['students'] }}</div><div class="stat-label">Students · {{ $stats['classes'] }} {{ Str::plural('class', $stats['classes']) }}</div></div></div>
    <div class="card stat"><div><div class="stat-value">{{ $stats['quizzes'] }}</div><div class="stat-label">Quizzes · {{ $stats['by_status']['published'] }} published, {{ $stats['by_status']['draft'] }} {{ Str::plural('draft', $stats['by_status']['draft']) }}</div></div></div>
    <div class="card stat"><div><div class="stat-value">{{ $stats['avg'] }}%</div><div class="stat-label">Average score · {{ $stats['submissions'] }} {{ Str::plural('submission', $stats['submissions']) }}</div></div></div>
    <a class="card stat hover" href="{{ route('teacher.grading') }}"><div><div class="stat-value">{{ $stats['pending'] }}</div><div class="stat-label">To grade</div></div></a>
</div>

<div class="grid grid-2 mb-3">
    <div class="card">
        <div class="card-head"><h3><i class="ri-bar-chart-2-line"></i> Average score by quiz</h3><a class="small bold" href="{{ route('teacher.quizzes') }}">All quizzes</a></div>
        @if ($stats['chart'])
            <div class="chart-box"><canvas id="avgChart"></canvas></div>
            @include('partials.line-chart', ['id' => 'avgChart', 'type' => 'bar', 'label' => 'Average %', 'data' => $stats['chart']])
        @else
            <div class="empty"><div class="ei"><i class="ri-bar-chart-box-line"></i></div><h3>No results yet</h3><p>Scores appear here once students submit quizzes.</p></div>
        @endif
    </div>

    <div class="card">
        <div class="card-head"><h3><i class="ri-broadcast-line"></i> Live now</h3><span class="pill pill-live">{{ $live->count() }} live</span></div>
        @if ($live->isEmpty())
            <div class="empty"><div class="ei"><i class="ri-cup-line"></i></div><h3>Nothing live</h3><p>Publish a quiz to see live progress here.</p></div>
        @else
            <div class="list">
                @foreach ($live as $quiz)
                    <a class="list-item c-{{ $quiz->schoolClass->color }}" href="{{ route('teacher.quizzes.results', $quiz->id) }}">
                        <span class="li-icon"><i class="ri-timer-flash-line"></i></span>
                        <span class="grow">
                            <span class="li-title truncate" style="display:block">{{ $quiz->title }}</span>
                            <span class="li-sub">{{ $quiz->schoolClass->name }} · {{ $quiz->end_time ? 'until '.H::date($quiz->end_time) : 'no deadline' }}</span>
                            <span class="progress mt-1" style="display:block"><span style="width:{{ H::pct($quiz->submitted_count, $quiz->schoolClass->students_count) }}%"></span></span>
                        </span>
                        <span class="bold small nowrap">{{ $quiz->submitted_count }}/{{ $quiz->schoolClass->students_count }}</span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</div>

<div class="grid grid-2">
    <div class="card">
        <div class="card-head"><h3><i class="ri-calendar-event-line"></i> Upcoming</h3>@if (Route::has('schedule'))<a class="small bold" href="{{ route('schedule') }}">Schedule</a>@endif</div>
        @if ($upcoming->isEmpty())
            <p class="muted">No scheduled quizzes. Set a start time when creating a quiz to schedule it.</p>
        @else
            <div class="list">
                @foreach ($upcoming as $quiz)
                    <a class="list-item c-{{ $quiz->schoolClass->color }}" href="{{ route('teacher.quizzes.questions', $quiz->id) }}">
                        <span class="li-icon"><i class="ri-calendar-schedule-line"></i></span>
                        <span class="grow"><span class="li-title truncate" style="display:block">{{ $quiz->title }}</span><span class="li-sub">{{ $quiz->schoolClass->name }}</span></span>
                        <span class="pill pill-upcoming" data-countdown-text="{{ H::iso($quiz->start_time) }}">{{ H::date($quiz->start_time) }}</span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    <div class="card">
        <div class="card-head"><h3><i class="ri-inbox-archive-line"></i> Recent submissions</h3></div>
        @if ($recent->isEmpty())
            <p class="muted">No submissions yet.</p>
        @else
            <div class="list">
                @foreach ($recent as $attempt)
                    <a class="list-item" href="{{ route('teacher.attempts.show', $attempt->id) }}">
                        <x-avatar :user="$attempt->student" size="sm" />
                        <span class="grow"><span class="li-title truncate" style="display:block">{{ $attempt->student->name }}</span><span class="li-sub truncate" style="display:block">{{ $attempt->quiz->title }} · {{ H::ago($attempt->submitted_at) }}</span></span>
                        @if ($attempt->needs_grading)<span class="pill pill-warn">To grade</span>@else<span class="pill pill-{{ H::tone($attempt->percent()) }}">{{ $attempt->percent() }}%</span>@endif
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</div>
@endsection
