@extends('layouts.app', ['title' => 'Grade · '.$attempt->student->name])

@section('content')
<div class="breadcrumb"><a href="{{ route('teacher.quizzes.results', $attempt->quiz_id) }}">{{ $attempt->quiz->title }}</a><i class="ri-arrow-right-s-line"></i><span>{{ $attempt->student->name }} · attempt {{ $attempt->attempt_number }}</span></div>

@include('partials.attempt-header')

@if ($attempt->status === 'cancelled')
    @include('partials.cancel-box', ['area' => 'teacher'])
@endif

<form method="post" action="{{ route('teacher.attempts.grade', $attempt->id) }}">
    @csrf
    <div class="stack">
    @foreach ($questions as $question)
        @php
            $answer = $answers->get($question->id);
            $points = $answer?->points_awarded;
            $state = $points === null
                ? ($question->type === 'short' && $answer?->answer_text ? 'pending' : '')
                : ($points >= $question->points ? 'correct' : 'wrong');
            $field = "points[q{$question->id}]";
        @endphp
        <div class="card review-q {{ $state }}">
            @include('partials.attempt-answer', ['number' => $loop->iteration])
            <div class="grid mt-2" style="grid-template-columns:140px minmax(0,1fr);gap:.75rem">
                <div class="field mb-0"><label>Points (max {{ H::score($question->points) }})</label>
                    <input type="number" name="{{ $field }}" step="0.25" min="{{ -$question->points }}" max="{{ $question->points }}" value="{{ $points === null ? '' : H::score($points) }}" placeholder="—" @if ($state === 'pending') autofocus @endif>
                    @if ($question->type === 'short')<div class="row mt-1" style="gap:.3rem"><button type="button" class="btn btn-ghost btn-sm" data-set-input="{{ $field }}" data-value="0">0</button><button type="button" class="btn btn-ghost btn-sm" data-set-input="{{ $field }}" data-value="{{ $question->points / 2 }}">½</button><button type="button" class="btn btn-ghost btn-sm" data-set-input="{{ $field }}" data-value="{{ $question->points }}">Full</button></div>@endif
                </div>
                <div class="field mb-0"><label>Feedback <span class="muted">(student sees this)</span></label><input type="text" name="feedback[q{{ $question->id }}]" value="{{ $answer?->feedback }}" placeholder="Optional comment" maxlength="500"></div>
            </div>
            @if ($answer?->graded_by)<div class="tiny muted mt-1"><i class="ri-user-star-line"></i> Graded by hand · {{ H::date($answer->graded_at) }}</div>@endif
        </div>
    @endforeach
    </div>
    @if ($attempt->status === 'submitted')
        <div class="row mt-3" style="justify-content:flex-end;position:sticky;bottom:1rem">
            <button class="btn btn-primary btn-lg" type="submit"><i class="ri-save-3-line"></i> Save grades</button>
            @if ($nextId)<button class="btn btn-ghost btn-lg" type="submit" name="next" value="{{ $nextId }}" style="background:var(--surface-solid)">Save &amp; next <i class="ri-arrow-right-line"></i></button>@endif
        </div>
    @endif
</form>
@endsection
