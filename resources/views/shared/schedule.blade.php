@extends('layouts.app', ['title' => 'Schedule'])

@section('content')
<div class="page-head"><div><h1>Schedule</h1><p>Quizzes from the last week and everything coming up.</p></div>
    @if ($user->isTeacher())<a class="btn btn-primary" href="{{ route('teacher.quizzes.create') }}"><i class="ri-add-line"></i> Schedule a quiz</a>@endif</div>

@if ($days->isEmpty())
    <div class="card"><div class="empty"><div class="ei"><i class="ri-calendar-2-line"></i></div><h3>Nothing on the calendar</h3><p>{{ $user->isTeacher() ? 'Give a quiz a start time to see it here.' : 'Scheduled quizzes appear here.' }}</p></div></div>
@else
    <div class="card">
        <div class="timeline">
            @foreach ($days as $date => $quizzes)
                @php($day = \Illuminate\Support\Carbon::parse($date))
                <div @class(['tl-day', 'today' => $day->isToday()]) style="{{ $day->lt(today()) ? 'opacity:.6' : '' }}">
                    <div class="tl-date">{{ $day->isToday() ? 'Today · ' : '' }}{{ H::day($day) }}</div>
                    <div class="stack-sm">
                        @foreach ($quizzes as $quiz)
                            <a class="card hover quiz-card c-{{ $quiz->schoolClass->color }}" style="padding:.9rem 1.1rem" href="{{ match ($user->role) { 'teacher' => route('teacher.quizzes.results', $quiz->id), 'admin' => route('admin.quizzes.show', $quiz->id), default => route('student.quizzes.show', $quiz->id) } }}">
                                <div class="row-between"><span class="qc-title">{{ $quiz->title }}</span><x-state-pill :state="$quiz->state()" /></div>
                                <div class="qc-meta">
                                    <span><i class="ri-team-line"></i> {{ $quiz->schoolClass->name }}</span>
                                    @if ($quiz->start_time)<span><i class="ri-play-circle-line"></i> {{ H::time($quiz->start_time) }}</span>@endif
                                    @if ($quiz->end_time)<span><i class="ri-flag-2-line"></i> Deadline {{ H::date($quiz->end_time) }}</span>@endif
                                    @if ($quiz->time_limit_minutes)<span><i class="ri-timer-line"></i> {{ $quiz->time_limit_minutes }} min</span>@endif
                                </div>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endif
@endsection
