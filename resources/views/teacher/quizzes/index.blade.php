@extends('layouts.app', ['title' => 'Quizzes'])

@section('content')
<div class="page-head">
    <div><h1>Quizzes</h1><p>Create, schedule and track every quiz you've made.</p></div>
    <a class="btn btn-primary" href="{{ route('teacher.quizzes.create') }}"><i class="ri-add-line"></i> New quiz</a>
</div>

<div class="tabs">
    @foreach (['all' => ['All', 'ri-apps-line'], 'live' => ['Live', 'ri-broadcast-line'], 'upcoming' => ['Upcoming', 'ri-calendar-event-line'], 'draft' => ['Drafts', 'ri-draft-line'], 'ended' => ['Ended', 'ri-history-line'], 'closed' => ['Closed', 'ri-lock-line']] as $key => [$label, $icon])
        <a href="?status={{ $key }}" @class(['active' => $filter === $key])><i class="{{ $icon }}"></i> {{ $label }} <span class="n">{{ $counts[$key] }}</span></a>
    @endforeach
</div>

@if ($quizzes->isEmpty())
    <div class="card"><div class="empty"><div class="ei"><i class="ri-file-add-line"></i></div><h3>No quizzes here</h3><p>Create a quiz, add questions, then publish it to a class.</p><a class="btn btn-primary" href="{{ route('teacher.quizzes.create') }}"><i class="ri-add-line"></i> New quiz</a></div></div>
@else
    <div class="grid grid-auto stagger">
        @foreach ($quizzes as $quiz)
            @php($members = $quiz->schoolClass->students_count)
            <div class="card quiz-card c-{{ $quiz->schoolClass->color }}">
                <div class="row-between"><span class="pill"><i class="ri-team-line"></i> {{ $quiz->schoolClass->name }}</span><x-state-pill :state="$quiz->state()" /></div>
                <a class="qc-title" href="{{ route('teacher.quizzes.questions', $quiz->id) }}">{{ $quiz->title }}</a>
                <div class="qc-meta">
                    <span><i class="ri-question-line"></i> {{ $quiz->questions_count }} questions</span>
                    <span><i class="ri-timer-line"></i> {{ $quiz->time_limit_minutes ? $quiz->time_limit_minutes.' min' : 'No limit' }}</span>
                    @if ($quiz->start_time)<span><i class="ri-play-circle-line"></i> {{ H::date($quiz->start_time) }}</span>@endif
                    @if ($quiz->end_time)<span><i class="ri-flag-2-line"></i> {{ H::date($quiz->end_time) }}</span>@endif
                </div>
                @if ($quiz->status !== 'draft')
                    <div><div class="row-between small mb-1"><span class="muted">Submitted</span><b>{{ $quiz->submitted_count }}/{{ $members }}</b></div><div class="progress"><span style="width:{{ H::pct($quiz->submitted_count, $members) }}%"></span></div></div>
                @endif
                <div class="qc-foot">
                    <div class="row" style="gap:.4rem">
                        <a class="btn btn-ghost btn-sm" href="{{ route('teacher.quizzes.questions', $quiz->id) }}"><i class="ri-edit-line"></i> Edit</a>
                        <a class="btn btn-ghost btn-sm" href="{{ route('teacher.quizzes.ai', $quiz->id) }}"><i class="ri-quill-pen-line"></i> AI helper</a>
                        @if (Route::has('teacher.quizzes.results'))<a class="btn btn-ghost btn-sm" href="{{ route('teacher.quizzes.results', $quiz->id) }}"><i class="ri-bar-chart-box-line"></i> Results</a>@endif
                    </div>
                    @if ($quiz->status === 'draft')
                        <form method="post" action="{{ route('teacher.quizzes.status', $quiz->id) }}">@csrf<input type="hidden" name="action" value="publish"><input type="hidden" name="back" value="/teacher/quizzes"><button class="btn btn-primary btn-sm"><i class="ri-rocket-line"></i> Publish</button></form>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
@endif
@endsection
