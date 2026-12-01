@extends('layouts.app', ['title' => $class->name])

@section('content')
<div class="breadcrumb"><a href="{{ route('admin.classes') }}">Classes</a><i class="ri-arrow-right-s-line"></i><span>{{ $class->name }}</span></div>
<div class="page-head"><div><h1>{{ $class->name }}</h1><p>{{ $class->subject ?: 'General' }} · taught by {{ $class->teacher->name }} · join code <b>{{ $class->join_code }}</b></p></div></div>

<div class="grid grid-2" style="align-items:start">
    <div class="card flush">
        <div class="card-head" style="padding:1.2rem 1.25rem 0"><h3><i class="ri-user-3-line"></i> Students ({{ $board->count() }})</h3></div>
        @if ($board->isEmpty())<p class="muted small" style="padding:0 1.25rem 1rem">No students yet.</p>@endif
        <div class="list" style="padding:0 1.25rem">
            @foreach ($board as $row)
                <a class="list-item" href="{{ Route::has('profile.show') ? route('profile.show', $row['user']->id) : '#' }}">
                    <span class="rank-num">{{ $row['rank'] ?? '–' }}</span><x-avatar :user="$row['user']" size="sm" />
                    <span class="grow"><span class="li-title" style="display:block">{{ $row['user']->name }}</span><span class="li-sub">{{ $row['user']->email }} · {{ $row['quizzes'] }} {{ Str::plural('quiz', $row['quizzes']) }}</span></span>
                    <b>{{ $row['quizzes'] ? $row['avg'].'%' : '—' }}</b>
                </a>
            @endforeach
        </div>
    </div>
    <div class="stack">
        <div class="card">
            <div class="card-head"><h3><i class="ri-file-list-3-line"></i> Quizzes</h3></div>
            @if ($quizzes->isEmpty())<p class="muted small mb-0">No quizzes yet.</p>@endif
            <div class="list">
                @foreach ($quizzes as $quiz)
                    <a class="list-item" href="{{ route('admin.quizzes.show', $quiz->id) }}">
                        <span class="grow"><span class="li-title truncate" style="display:block">{{ $quiz->title }}</span><span class="li-sub">{{ $quiz->questions_count }} questions · {{ $quiz->submissions_count }} submissions · {{ $quiz->time_limit_minutes ? $quiz->time_limit_minutes.' min' : 'no limit' }}</span></span>
                        <x-state-pill :state="$quiz->state()" />
                    </a>
                @endforeach
            </div>
        </div>
        <div class="card">
            <div class="card-head"><h3><i class="ri-megaphone-line"></i> Announcements</h3></div>
            @if ($announcements->isEmpty())<p class="muted small mb-0">No announcements.</p>@endif
            <div class="list">
                @foreach ($announcements as $announcement)
                    <div class="list-item" style="align-items:flex-start"><span class="li-icon" style="--c:#a82d5c"><i class="ri-megaphone-line"></i></span><div class="grow"><div class="li-title">{{ $announcement->title }}</div>@if ($announcement->body)<div class="small" style="white-space:pre-wrap">{{ $announcement->body }}</div>@endif<div class="tiny muted">{{ H::ago($announcement->created_at) }}</div></div></div>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endsection
