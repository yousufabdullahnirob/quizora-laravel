@extends('layouts.app', ['title' => 'Review · '.$attempt->quiz->title])

@section('content')
@php
    $quiz = $attempt->quiz;
    $percent = $attempt->percent();
    $passed = $percent >= $quiz->pass_percent;
    $graded = $visible && ! $attempt->needs_grading;
@endphp
<div class="breadcrumb"><a href="{{ route('student.results') }}">Results</a><i class="ri-arrow-right-s-line"></i><a href="{{ route('student.quizzes.show', $quiz->id) }}">{{ $quiz->title }}</a><i class="ri-arrow-right-s-line"></i><span>Attempt {{ $attempt->attempt_number }}</span></div>

<section class="card mb-3" style="padding:1.6rem" @if ($graded && $passed) data-celebrate @endif>
    <div class="row wrap" style="gap:1.75rem">
        @if ($graded)
            <div class="ring-score {{ H::tone($percent) }}" style="--p:{{ $percent }};--size:150px"><div><div class="v">{{ $percent }}%</div><div class="l">{{ H::score($attempt->score) }} / {{ H::score($attempt->max_score) }}</div></div></div>
        @else
            <div class="ring-score" style="--p:100;--col:var(--border);--size:150px"><div><div class="v" style="font-size:2rem"><i class="ri-{{ $visible ? 'quill-pen-line' : 'eye-off-line' }}"></i></div><div class="l">{{ $visible ? 'Being graded' : 'Results hidden' }}</div></div></div>
        @endif
        <div class="grow" style="min-width:240px">
            <h1 class="mb-1">{{ $quiz->title }}</h1>
            @if ($graded)
                <h3 style="color:var({{ $passed ? '--success' : '--danger' }})">{{ $passed ? ($percent === 100 ? 'Perfect score' : ($percent >= 80 ? 'Excellent work — you passed' : 'You passed')) : 'Not passed this time' }}</h3>
            @elseif (! $visible)
                <p class="muted">Submitted. Your score will appear {{ $quiz->show_results === 'after_deadline' ? 'after the deadline ('.H::date($quiz->resultsReleaseAt()).')' : 'when your teacher releases the results' }}. You'll get a notification.</p>
            @else
                <p class="muted">Some short answers are waiting for your teacher to grade them. Your current score is <b>{{ H::score($attempt->score) }}/{{ H::score($attempt->max_score) }}</b>.</p>
            @endif
            <div class="row wrap" style="gap:.4rem">
                <span class="pill"><i class="ri-calendar-line"></i> {{ H::date($attempt->submitted_at) }}</span>
                <span class="pill"><i class="ri-hourglass-line"></i> {{ H::duration($attempt->started_at->diffInSeconds($attempt->submitted_at)) }}</span>
                @if ($attempt->is_late)<span class="pill pill-late">Late</span>@endif
                @if ($attempt->auto_submitted)<span class="pill"><i class="ri-timer-line"></i> Auto-submitted</span>@endif
                <span class="pill">Pass mark {{ $quiz->pass_percent }}%</span>
            </div>
        </div>
        <div class="row wrap no-print">
            <a class="btn btn-ghost" href="{{ route('student.quizzes.show', $quiz->id) }}"><i class="ri-arrow-left-line"></i> Quiz</a>
            <a class="btn btn-primary" href="{{ route('student.dashboard') }}"><i class="ri-home-5-line"></i> Dashboard</a>
        </div>
    </div>
</section>

<div class="stack">
    @foreach ($questions as $question)
        @php
            $answer = $answers->get($question->id);
            $selected = $answer?->selectedIds() ?? [];
            $points = $answer?->points_awarded;
            $state = $points === null
                ? ($question->type === 'short' && $answer?->answer_text ? 'pending' : '')
                : ($points >= $question->points ? 'correct' : 'wrong');
        @endphp
        <div class="card review-q {{ $state }}">
            <div class="row-between mb-1">
                <span class="q-num">Question {{ $loop->iteration }}</span>
                @if ($state === 'pending')
                    <span class="pill pill-warn"><i class="ri-quill-pen-line"></i> Awaiting grade</span>
                @else
                    <span class="pill pill-{{ $state === 'correct' ? 'good' : ($points > 0 ? 'mid' : 'bad') }}"><i class="ri-{{ $state === 'correct' ? 'check' : 'close' }}-line"></i> {{ H::score($points) }} / {{ H::score($question->points) }}</span>
                @endif
            </div>
            <div class="q-text" style="margin:.3rem 0 1rem;font-size:1.02rem">{{ $question->question_text }}</div>
            @if ($question->type === 'short')
                <div class="label mb-1">Your answer</div>
                <div class="answer-box">{{ $answer?->answer_text ?: '— no answer —' }}</div>
                @if ($question->model_answer && $state !== 'correct')<div class="small mt-1"><span class="muted">Accepted answer:</span> <b style="color:var(--success)">{{ explode('|', $question->model_answer)[0] }}</b></div>@endif
            @else
                <div class="options">
                    @foreach ($question->options as $option)
                        @php($picked = in_array($option->id, $selected, true))
                        <div @class(['option static', 'is-correct' => $option->is_correct, 'is-wrong' => $picked && ! $option->is_correct])>
                            <span class="key">{{ $question->type === 'truefalse' ? ($loop->first ? 'T' : 'F') : chr(65 + $loop->index) }}</span><span class="grow">{{ $option->option_text }}</span>
                            @if ($picked)<span class="tiny bold">Your answer</span>@endif
                            @if ($option->is_correct)<i class="ri-checkbox-circle-fill" style="color:var(--success);font-size:1.2rem"></i>@endif
                        </div>
                    @endforeach
                </div>
                @if (! $selected)<div class="small muted mt-1">You skipped this question.</div>@endif
            @endif
            @if ($question->explanation)<div class="explain"><i class="ri-lightbulb-flash-line"></i> <b>Explanation:</b> {{ $question->explanation }}</div>@endif
            @if ($answer?->feedback)<div class="explain"><i class="ri-chat-quote-line"></i> <b>Teacher's feedback:</b> {{ $answer->feedback }}</div>@endif
        </div>
    @endforeach
</div>
@endsection
