@extends('layouts.app', ['title' => 'Attempt · '.$attempt->student->name])

@section('content')
<div class="breadcrumb"><a href="{{ route('admin.attempts') }}">Exam attempts</a><i class="ri-arrow-right-s-line"></i><a href="{{ route('admin.quizzes.show', $attempt->quiz_id) }}">{{ $attempt->quiz->title }}</a><i class="ri-arrow-right-s-line"></i><span>{{ $attempt->student->name }} · attempt {{ $attempt->attempt_number }}</span></div>

@include('partials.attempt-header')

@if ($attempt->status === 'cancelled')
    @include('partials.cancel-box', ['area' => 'admin'])
@endif

<div class="stack">
    @foreach ($questions as $question)
        @php($answer = $answers->get($question->id))
        <div class="card review-q">
            @include('partials.attempt-answer', ['number' => $loop->iteration, 'showAwarded' => true])
            @if ($answer?->feedback)<div class="explain"><i class="ri-chat-quote-line"></i> <b>Teacher's feedback:</b> {{ $answer->feedback }}</div>@endif
        </div>
    @endforeach
</div>
@endsection
