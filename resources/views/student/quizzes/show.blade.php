@extends('layouts.app', ['title' => $quiz->title])

@section('content')
<div class="breadcrumb"><a href="{{ route('student.quizzes') }}">Quizzes</a><i class="ri-arrow-right-s-line"></i><a href="{{ route('student.classes.show', $quiz->class_id) }}">{{ $quiz->schoolClass->name }}</a><i class="ri-arrow-right-s-line"></i><span>{{ $quiz->title }}</span></div>

<div class="grid" style="grid-template-columns:minmax(0,1.4fr) minmax(0,1fr);align-items:start" id="introLayout">
    <div class="stack">
        <section class="hero">
            <div class="row wrap mb-1" style="gap:.4rem"><span class="pill">{{ $quiz->schoolClass->name }}</span><x-state-pill :state="$quiz->view_state" /></div>
            <h1>{{ $quiz->title }}</h1>
            <p>by {{ $quiz->schoolClass->teacher->name }}</p>
            @if ($quiz->view_state['key'] === 'upcoming')
                <div class="mt-2"><div class="small mb-1" style="opacity:.85;font-weight:700">Opens in</div>
                    <div class="countdown" data-countdown="{{ H::iso($quiz->start_time) }}" data-reload-on-zero>
                        <div class="cd"><b data-d>0</b><small>days</small></div><div class="cd"><b data-h>0</b><small>hrs</small></div><div class="cd"><b data-m>0</b><small>min</small></div><div class="cd"><b data-s>0</b><small>sec</small></div>
                    </div></div>
            @endif
        </section>

        <div class="card">
            <div class="card-head"><h3><i class="ri-information-line"></i> Instructions</h3></div>
            @if ($quiz->description)<p style="white-space:pre-wrap">{{ $quiz->description }}</p>@endif
            <ul class="small" style="padding-left:1.1rem;margin:0;line-height:1.9">
                <li><b>Do not leave the exam screen.</b> Until you submit, switching tab or app, exiting full screen, going back, refreshing, closing the page, opening another page or letting the screen turn off will <b>cancel your exam</b>.</li>
                <li><b>Keep the internet on.</b> Turning off mobile data or Wi-Fi, or losing the network, also <b>cancels your exam</b>.</li>
                <li>A slow connection gets <b>{{ config('quizora.connection_timeout_seconds') }} seconds</b> to recover. Turning the internet off cancels at once.</li>
                <li>A cancelled exam <b>cannot be taken again</b>. After an internet problem you may ask your teacher, who decides.</li>
                <li>Before you start: charge your device, turn on <b>Do Not Disturb</b> (a call or pop-up can cancel the exam) and set a long screen timeout.</li>
                <li>Your answers are <b>saved automatically</b> as you go.</li>
                @if ($quiz->time_limit_minutes)<li>You have <b>{{ $quiz->time_limit_minutes }} minutes</b> once you start, no more and no less. The quiz <b>submits itself</b> when time runs out. You can submit earlier.</li>@endif
                @if ($quiz->end_time && ! $quiz->allow_late && $quiz->time_limit_minutes)<li>You must <b>start</b> before <b>{{ H::date($quiz->end_time) }}</b>. You still get the full time.</li>@endif
                @if ($quiz->end_time && ! $quiz->allow_late && ! $quiz->time_limit_minutes)<li>It must be submitted before <b>{{ H::date($quiz->end_time) }}</b>.</li>@endif
                @if ($quiz->end_time && $quiz->allow_late)<li>Deadline <b>{{ H::date($quiz->end_time) }}</b>; {{ $quiz->time_limit_minutes ? 'later starts' : 'later submissions' }} are accepted but marked <b>late</b>.</li>@endif
                @if ($quiz->negative_marking > 0)<li><b>Negative marking:</b> wrong answers lose {{ (int) round($quiz->negative_marking * 100) }}% of the question's points. Blank answers lose nothing.</li>@endif
                <li>Results: <b>{{ ['immediately' => 'right after you submit', 'after_deadline' => 'after the deadline', 'manual' => 'when your teacher releases them'][$quiz->show_results] }}</b>.</li>
            </ul>
        </div>

        @if ($attempts->isNotEmpty())
        <div class="card">
            <div class="card-head"><h3><i class="ri-history-line"></i> Your attempts</h3></div>
            <div class="list">
                @foreach ($attempts as $attempt)
                    <a class="list-item" href="{{ $attempt->status === 'in_progress' ? route('student.attempts.take', $attempt->id) : route('student.attempts.show', $attempt->id) }}">
                        <span class="rank-num">#{{ $attempt->attempt_number }}</span>
                        <span class="grow">
                            <span class="li-title" style="display:block">{{ match ($attempt->status) { 'in_progress' => 'In progress', 'cancelled' => 'Cancelled '.H::date($attempt->cancelled_at), default => 'Submitted '.H::date($attempt->submitted_at) } }}</span>
                            <span class="li-sub">{{ $attempt->status === 'cancelled' ? \App\Models\Attempt::reasonText($attempt->cancel_reason).' · ' : '' }}{{ $attempt->is_late ? 'Late · ' : '' }}{{ $attempt->auto_submitted ? 'Auto-submitted · ' : '' }}Started {{ H::date($attempt->started_at) }}</span>
                        </span>
                        @if ($attempt->status === 'in_progress')<span class="pill pill-info">Resume</span>
                        @elseif ($attempt->status === 'cancelled')<span class="pill pill-danger"><i class="ri-forbid-line"></i> Cancelled</span>
                        @elseif (! $visible)<span class="pill"><i class="ri-eye-off-line"></i> Hidden</span>
                        @elseif ($attempt->needs_grading)<span class="pill pill-warn">Being graded</span>
                        @else<span class="pill pill-{{ H::tone($attempt->percent()) }}">{{ H::score($attempt->score) }}/{{ H::score($attempt->max_score) }} · {{ $attempt->percent() }}%</span>@endif
                    </a>
                @endforeach
            </div>
        </div>
        @endif
    </div>

    <div class="card" style="position:sticky;top:calc(var(--topbar-h) + 1rem)">
        <div class="grid grid-2 mb-2">
            <div class="stat"><div><div class="stat-value">{{ $quiz->questions_count }}</div><div class="stat-label">Questions</div></div></div>
            <div class="stat"><div><div class="stat-value">{{ H::score($quiz->total_points ?? 0) }}</div><div class="stat-label">Points</div></div></div>
            <div class="stat"><div><div class="stat-value">{{ $quiz->time_limit_minutes ? $quiz->time_limit_minutes.'m' : '∞' }}</div><div class="stat-label">Time limit</div></div></div>
            <div class="stat"><div><div class="stat-value">{{ $quiz->attempts_left ?? '∞' }}</div><div class="stat-label">Tries left</div></div></div>
        </div>
        <div class="stack-sm small mb-2">
            <div class="row-between"><span class="muted"><i class="ri-play-circle-line"></i> Opens</span><b>{{ $quiz->start_time ? H::date($quiz->start_time) : 'Now' }}</b></div>
            <div class="row-between"><span class="muted"><i class="ri-flag-2-line"></i> Deadline</span><b>{{ $quiz->end_time ? H::date($quiz->end_time) : 'None' }}</b></div>
            <div class="row-between"><span class="muted"><i class="ri-medal-line"></i> Pass mark</span><b>{{ $quiz->pass_percent }}%</b></div>
        </div>
        @if ($quiz->retake_until)
            <div class="alert alert-info"><i class="ri-restart-line"></i><span>Your teacher gave you a new chance. Start before <b>{{ H::date($quiz->retake_until) }}</b>.</span></div>
        @endif
        @if ($quiz->in_progress_id)
            <form method="post" action="{{ route('student.quizzes.start', $quiz->id) }}">@csrf<button class="btn btn-primary btn-lg btn-block"><i class="ri-play-circle-line"></i> Resume quiz</button></form>
        @elseif ($quiz->can_start)
            <form method="post" action="{{ route('student.quizzes.start', $quiz->id) }}" data-confirm="{{ $quiz->time_limit_minutes ? 'The '.$quiz->time_limit_minutes.'-minute timer starts now.' : 'Start the exam now?' }} If you leave the exam screen or lose the internet before submitting, the exam will be cancelled and you cannot retake it. Ready?">
                @csrf<button class="btn btn-primary btn-lg btn-block"><i class="ri-rocket-2-line"></i> {{ $quiz->my_submitted ? 'Start another attempt' : 'Start quiz' }}</button>
            </form>
        @else
            <button class="btn btn-lg btn-block" disabled><i class="ri-lock-line"></i>
                {{ $quiz->my_cancelled ? 'Exam cancelled — no retake' : ($quiz->view_state['key'] === 'upcoming' ? 'Not open yet' : ($quiz->attempts_left === 0 ? 'No attempts left' : (! $quiz->questions_count ? 'No questions yet' : 'Closed'))) }}</button>
        @endif
    </div>
</div>
<style>@media (max-width: 960px) { #introLayout { grid-template-columns: minmax(0, 1fr) !important; } #introLayout > .card { position: static !important; } }</style>
@endsection
