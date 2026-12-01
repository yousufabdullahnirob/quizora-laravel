@extends('layouts.app', ['title' => 'Quizzes'])

@section('content')
<div class="page-head"><div><h1>Quizzes</h1><p>Everything from your classes, sorted by what needs doing first.</p></div></div>

<div class="tabs">
    @foreach (['todo' => ['To do', 'ri-fire-line'], 'upcoming' => ['Upcoming', 'ri-calendar-event-line'], 'done' => ['Completed', 'ri-checkbox-circle-line'], 'missed' => ['Missed', 'ri-close-circle-line']] as $key => [$label, $icon])
        <a href="?tab={{ $key }}" @class(['active' => $tab === $key])><i class="{{ $icon }}"></i> {{ $label }} <span class="n">{{ $counts[$key] }}</span></a>
    @endforeach
</div>

@if ($quizzes->isEmpty())
    <div class="card"><div class="empty">
        <div class="ei"><i class="{{ ['todo' => 'ri-cup-line', 'upcoming' => 'ri-calendar-line', 'done' => 'ri-file-list-line', 'missed' => 'ri-emotion-happy-line'][$tab] }}"></i></div>
        <h3>{{ ['todo' => 'Nothing to do right now', 'upcoming' => 'Nothing scheduled', 'done' => 'No completed quizzes yet', 'missed' => "You haven't missed anything"][$tab] }}</h3>
        @if ($tab === 'todo')<p>New quizzes from your classes will appear here — you'll get a notification too.</p>@endif
    </div></div>
@else
    <div class="grid grid-auto stagger">@foreach ($quizzes as $quiz) @include('student.quizzes.card') @endforeach</div>
@endif
@endsection
