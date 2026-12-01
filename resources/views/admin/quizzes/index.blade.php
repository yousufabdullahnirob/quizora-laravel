@extends('layouts.app', ['title' => 'Quizzes'])

@section('content')
<div class="page-head"><div><h1>All quizzes</h1><p>Every quiz from every teacher.</p></div></div>

<form class="card row wrap mb-3" method="get" action="{{ route('admin.quizzes') }}" style="padding:1rem">
    <div class="input-icon grow" style="min-width:220px"><i class="ri-search-line"></i><input type="search" name="q" value="{{ $q }}" placeholder="Search quiz title…"></div>
    <select name="status" style="width:auto"><option value="">All statuses</option>@foreach (['published', 'draft', 'closed'] as $s)<option value="{{ $s }}" @selected($status === $s)>{{ ucfirst($s) }}</option>@endforeach</select>
    <button class="btn btn-primary"><i class="ri-search-line"></i> Search</button>
</form>

<div class="card flush">
    @if ($quizzes->isEmpty())
        <div class="empty"><div class="ei"><i class="ri-file-list-3-line"></i></div><h3>No quizzes found</h3></div>
    @else
    <div class="table-wrap"><table class="table responsive">
        <thead><tr><th>Quiz</th><th>Teacher</th><th>State</th><th>Timer</th><th>Questions</th><th>Submissions</th></tr></thead>
        <tbody>
        @foreach ($quizzes as $quiz)
            <tr>
                <td class="main-cell"><a class="bold" href="{{ route('admin.quizzes.show', $quiz->id) }}">{{ $quiz->title }}</a><div class="tiny muted">{{ $quiz->schoolClass->name }}</div></td>
                <td data-label="Teacher">{{ $quiz->teacher->name }}</td>
                <td data-label="State"><x-state-pill :state="$quiz->state()" /></td>
                <td data-label="Timer">{{ $quiz->time_limit_minutes ? $quiz->time_limit_minutes.' min' : 'No limit' }}</td>
                <td data-label="Questions">{{ $quiz->questions_count }}</td>
                <td data-label="Submissions">{{ $quiz->submissions_count }}</td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @include('partials.pagination', ['paginator' => $quizzes])
    @endif
</div>
@endsection
