@extends('layouts.app', ['title' => 'Exam cancelled'])

@section('content')
<div class="breadcrumb"><a href="{{ route('student.quizzes') }}">Quizzes</a><i class="ri-arrow-right-s-line"></i><a href="{{ route('student.quizzes.show', $attempt->quiz_id) }}">{{ $attempt->quiz->title }}</a><i class="ri-arrow-right-s-line"></i><span>Attempt {{ $attempt->attempt_number }}</span></div>

<section class="card cancel-box" style="max-width:640px;margin:0 auto;padding:1.8rem;text-align:center">
    <div style="font-size:3rem;line-height:1" class="cancel-title"><i class="ri-forbid-line"></i></div>
    <h1 class="cancel-title mb-1">Exam cancelled</h1>
    <p><b>{{ $attempt->quiz->title }}</b></p>
    <p class="mb-1"><b>Reason:</b> {{ \App\Models\Attempt::reasonText($attempt->cancel_reason) }}</p>
    <p class="small muted">Cancelled {{ H::date($attempt->cancelled_at) }}. This attempt has no score.</p>
    @if ($attempt->hasOpenRetake())
        <div class="alert alert-info"><i class="ri-restart-line"></i><span>Your teacher gave you a new chance. Start it from the quiz page before <b>{{ H::date($attempt->retake_until) }}</b>.</span></div>
    @elseif ($attempt->retake_until)
        <p class="small muted">A new chance was given for this attempt.</p>
    @elseif ($attempt->canBeGrantedRetake())
        @if ($attempt->retake_requested_at)
            <div class="alert alert-info"><i class="ri-send-plane-line"></i><span>Your request was sent to your teacher {{ H::ago($attempt->retake_requested_at) }}. You will get a notification if a new chance is given.</span></div>
        @else
            <p class="small">If your internet caused this, tell your teacher. Only your teacher can decide to let you take the exam again.</p>
            <form method="post" action="{{ route('student.attempts.request-retake', $attempt->id) }}" class="mb-2">@csrf<button class="btn btn-primary" type="submit"><i class="ri-send-plane-line"></i> Ask my teacher for a new chance</button></form>
        @endif
    @else
        <p class="small muted">You cannot take this quiz again. If you think this was a mistake, contact your teacher.</p>
    @endif
    <div class="row wrap" style="justify-content:center">
        <a class="btn btn-ghost" href="{{ route('student.quizzes.show', $attempt->quiz_id) }}"><i class="ri-arrow-left-line"></i> Quiz</a>
        <a class="btn btn-ghost" href="{{ route('student.dashboard') }}"><i class="ri-home-5-line"></i> Dashboard</a>
    </div>
</section>
@endsection
