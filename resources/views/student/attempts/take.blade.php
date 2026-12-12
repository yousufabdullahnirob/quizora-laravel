<!DOCTYPE html>
<html lang="en">
<head>
@include('partials.head', ['title' => $attempt->quiz->title])
</head>
<body class="exam-mode">
{{-- No menus or links here: the student can only answer and submit. --}}
@php($quiz = $attempt->quiz)
<div class="exam-overlay" id="examGate">
    <div class="card">
        <h2 class="mb-1"><i class="ri-lock-line"></i> {{ $quiz->title }}</h2>
        <p class="mb-1">Read this before you enter. <b>Your exam will be cancelled</b> if, before submitting, you:</p>
        <ul class="small exam-rules">
            <li>switch to another tab, app or window, or minimise the browser</li>
            <li>exit full screen (Esc, swipe or back gesture)</li>
            <li>go back, refresh or close this page, or open another page</li>
            <li><b>take a screenshot</b>, or print or save the exam page</li>
            <li>let the screen turn off or lock</li>
            <li><b>turn off mobile data or Wi-Fi</b> (cancelled at once)</li>
            <li><b>stay without a working connection for {{ config('quizora.connection_timeout_seconds') }} seconds</b></li>
            <li>answer a call, or open the notification panel or a pop-up over the exam</li>
        </ul>
        <p class="small">A cancelled exam <b>cannot be taken again</b>.</p>
        <p class="small muted">Turn on <b>Do Not Disturb</b> now. The timer is already running, and <b>the lock is already on</b>: do not leave this screen. Questions appear after you press the button.</p>
        <noscript><p class="small cancel-title">Turn on JavaScript to take this exam.</p></noscript>
        <button type="button" class="btn btn-primary btn-lg btn-block" id="examStart"><i class="ri-fullscreen-line"></i> Enter exam</button>
    </div>
</div>

<div class="exam-overlay dim hidden" id="submitModal" role="dialog" aria-modal="true">
    <div class="card">
        <h3 class="mb-1">Submit your exam now?</h3>
        <p id="submitSummary" style="white-space:pre-line"></p>
        <div class="row" style="justify-content:flex-end">
            <button type="button" class="btn btn-ghost" id="submitCancel">Keep working</button>
            <button type="button" class="btn btn-primary" id="submitConfirm"><i class="ri-send-plane-2-line"></i> Submit</button>
        </div>
    </div>
</div>

<div class="exam-overlay hidden" id="cancelScreen" role="alertdialog">
    <div class="card cancel-box" style="text-align:center">
        <h1 class="cancel-title"><i class="ri-forbid-line"></i> Exam cancelled</h1>
        <p><b>Reason:</b> <span id="cancelText"></span></p>
        <p class="small muted" id="cancelStatus">Recording this… keep this page open.</p>
    </div>
</div>

<div class="alert alert-warn hidden" id="linkWarning" role="alert" style="position:fixed;left:50%;top:.75rem;transform:translateX(-50%);z-index:95;width:min(560px,94vw);background:var(--surface-solid)">
    <i class="ri-signal-wifi-error-line"></i><span id="linkWarningText"></span>
</div>

<div class="exam-overlay hidden" id="waitScreen" role="alertdialog">
    <div class="card" style="text-align:center">
        <h2 class="mb-1"><i class="ri-wifi-off-line"></i> No reply from the server</h2>
        <p>Your questions are hidden until the connection is back. Keep this page open.</p>
        <p class="small muted mb-0">If the problem is on your side, the exam is cancelled. If our server was down, you continue and get the lost time back.</p>
    </div>
</div>

<main class="exam-shell hidden" id="examShell">
<form id="quizForm" class="no-copy" method="post" action="{{ route('student.attempts.submit', $attempt->id) }}"
      data-attempt="{{ $attempt->id }}" data-deadline="{{ H::iso($attempt->deadline_at) }}" data-server-now="{{ now()->getTimestampMs() }}"
      data-started="{{ H::iso($attempt->started_at) }}" data-reasons="{{ json_encode(\App\Models\Attempt::CANCEL_REASONS) }}"
      data-heartbeat="{{ config('quizora.heartbeat_seconds') }}" data-warn="{{ config('quizora.connection_warning_seconds') }}"
      data-timeout="{{ config('quizora.connection_timeout_seconds') }}" data-offline-grace="{{ config('quizora.offline_grace_seconds') }}">
    @csrf
    <input type="hidden" name="auto" value="0">

    <div class="row-between mb-2">
        <div><div class="breadcrumb mb-0"><span>{{ $quiz->schoolClass->name }}</span><i class="ri-arrow-right-s-line"></i><span>Attempt {{ $attempt->attempt_number }}</span></div><h1 class="mb-0" style="font-size:1.35rem">{{ $quiz->title }}</h1></div>
        <span class="save-state" id="saveState"><i class="ri-cloud-line"></i> All changes saved</span>
    </div>

    <div class="take-wrap">
        <div class="card" style="padding:1.6rem">
            <div class="progress mb-3"><span id="progressBar" style="width:0%"></span></div>
            <div id="questionList"></div>
            <div class="q-nav">
                <button type="button" class="btn btn-ghost" data-prev><i class="ri-arrow-left-line"></i> Previous</button>
                <button type="button" class="btn btn-primary" data-next>Next <i class="ri-arrow-right-line"></i></button>
            </div>
        </div>

        <aside class="take-side stack">
            <div class="timer" id="timer">
                <i class="ri-{{ $attempt->deadline_at ? 'timer-flash-line' : 'time-line' }}"></i>
                <div class="grow"><div class="tl" id="timerLabel">{{ $attempt->deadline_at ? 'Time left' : 'Time spent' }}</div><div class="tv" id="timerValue">--:--</div></div>
                <button type="button" class="btn btn-light btn-sm btn-icon" data-toggle-palette title="Question list"><i class="ri-grid-line"></i></button>
            </div>
            <div class="card palette-card" id="paletteCard">
                <div class="row-between mb-2"><b>Questions</b><span class="small muted"><span id="answeredCount">0</span>/{{ $questionCount }} answered</span></div>
                <div class="palette" id="palette">
                    @for ($i = 0; $i < $questionCount; $i++)<button type="button" data-goto="{{ $i }}">{{ $i + 1 }}</button>@endfor
                </div>
                <div class="legend mt-2"><span><i class="sw" style="background:rgba(16,185,129,.2);border-color:rgba(16,185,129,.5)"></i> Answered</span><span><i class="sw"></i> Not answered</span><span><i class="sw" style="background:var(--warning);border-color:var(--warning);border-radius:50%"></i> For review</span></div>
            </div>
            <button type="submit" class="btn btn-primary btn-lg btn-block" id="submitBtn"><i class="ri-send-plane-2-line"></i> Submit quiz</button>
        </aside>
    </div>
</form>
</main>

@include('partials.flash')
<script src="/js/app.js?v={{ filemtime(public_path('js/app.js')) }}"></script>
<script src="/js/quiz.js?v={{ filemtime(public_path('js/quiz.js')) }}"></script>
</body>
</html>
