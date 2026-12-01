@extends('layouts.app', ['title' => $quiz->title])

@section('content')
<div class="breadcrumb"><a href="{{ route('admin.quizzes') }}">Quizzes</a><i class="ri-arrow-right-s-line"></i><span>{{ $quiz->title }}</span></div>
<div class="page-head"><div>
    <div class="row wrap mb-1"><x-state-pill :state="$quiz->state()" /><span class="pill"><i class="ri-timer-line"></i> {{ $quiz->time_limit_minutes ? $quiz->time_limit_minutes.' min' : 'No time limit' }}</span></div>
    <h1>{{ $quiz->title }}</h1>
    <p>{{ $quiz->schoolClass->name }} · by {{ $quiz->teacher->name }}{{ $quiz->end_time ? ' · deadline '.H::date($quiz->end_time) : '' }}</p>
</div></div>

@include('partials.retake-all', ['area' => 'admin'])

<div class="grid grid-4 mb-3">
    <div class="card stat"><div><div class="stat-value">{{ $summary['submitted'] }}/{{ $summary['members'] }}</div><div class="stat-label">Submitted</div></div></div>
    <div class="card stat"><div><div class="stat-value">{{ $summary['avg'] }}%</div><div class="stat-label">Average · high {{ $summary['high'] }}% · low {{ $summary['low'] }}%</div></div></div>
    <div class="card stat"><div><div class="stat-value">{{ $summary['pass_rate'] }}%</div><div class="stat-label">Pass rate</div></div></div>
    <div class="card stat"><div><div class="stat-value">{{ $summary['pending'] }}</div><div class="stat-label">To grade</div></div></div>
</div>

<div class="grid grid-2 mb-3" style="align-items:start">
    <div class="card flush">
        <div class="card-head" style="padding:1.2rem 1.25rem 0"><h3><i class="ri-inbox-line"></i> Submitted ({{ $submitted->count() }})</h3></div>
        @if ($submitted->isEmpty())<p class="muted small" style="padding:0 1.25rem 1rem">No submissions yet.</p>@endif
        <div class="list" style="padding:0 1.25rem">
            @foreach ($submitted as $r)
                <a class="list-item" href="{{ route('admin.attempts.show', $r['latest']->id) }}">
                    <x-avatar :user="$r['user']" size="sm" />
                    <span class="grow"><span class="li-title" style="display:block">{{ $r['user']->name }}</span><span class="li-sub">{{ $r['submitted_count'] }} {{ Str::plural('attempt', $r['submitted_count']) }} · {{ H::date($r['latest']->submitted_at) }}{{ $r['late'] ? ' · late' : '' }}</span></span>
                    @if ($r['best'])<span class="pill pill-{{ H::tone($r['best']->percent()) }}">{{ $r['best']->percent() }}%</span>@else<span class="pill pill-warn">To grade</span>@endif
                </a>
            @endforeach
        </div>
    </div>
    <div class="card flush">
        <div class="card-head" style="padding:1.2rem 1.25rem 0"><h3><i class="ri-time-line"></i> Not submitted ({{ $not_submitted->count() }})</h3></div>
        @if ($not_submitted->isEmpty())<p class="muted small" style="padding:0 1.25rem 1rem">Everyone has submitted.</p>@endif
        <div class="list" style="padding:0 1.25rem">
            @foreach ($not_submitted as $r)
                <a class="list-item" href="{{ $r['cancelled'] ? route('admin.attempts.show', $r['cancelled']->id) : '#' }}">
                    <x-avatar :user="$r['user']" size="sm" />
                    <span class="grow"><span class="li-title" style="display:block">{{ $r['user']->name }}</span><span class="li-sub">{{ $r['cancelled'] ? \App\Models\Attempt::reasonText($r['cancelled']->cancel_reason) : $r['user']->email }}</span></span>
                    @if ($r['in_progress'])<span class="pill pill-info">In progress</span>@elseif ($r['cancelled'])<span class="pill pill-danger">Cancelled</span>@else<span class="pill">Not started</span>@endif
                </a>
            @endforeach
        </div>
    </div>
</div>

<h2><i class="ri-questionnaire-line"></i> Questions ({{ $analysis->count() }})</h2>
@include('partials.question-analysis')
@endsection
