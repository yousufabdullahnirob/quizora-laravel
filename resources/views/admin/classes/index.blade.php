@extends('layouts.app', ['title' => 'Classes'])

@section('content')
<div class="page-head"><div><h1>All classes</h1><p>Every class on the platform.</p></div></div>
<div class="card flush">
    @if ($classes->isEmpty())
        <div class="empty"><div class="ei"><i class="ri-team-line"></i></div><h3>No classes yet</h3></div>
    @else
    <div class="table-wrap"><table class="table responsive">
        <thead><tr><th>Class</th><th>Teacher</th><th>Join code</th><th>Students</th><th>Quizzes</th><th>Created</th></tr></thead>
        <tbody>
        @foreach ($classes as $class)
            <tr>
                <td class="main-cell"><a class="bold" href="{{ route('admin.classes.show', $class->id) }}">{{ $class->name }}</a><div class="tiny muted">{{ $class->subject ?: 'General' }}</div></td>
                <td data-label="Teacher">{{ $class->teacher->name }}</td>
                <td data-label="Join code"><span class="code-chip">{{ $class->join_code }}</span></td>
                <td data-label="Students">{{ $class->students_count }}</td>
                <td data-label="Quizzes">{{ $class->quizzes_count }}</td>
                <td data-label="Created" class="small">{{ H::day($class->created_at) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @include('partials.pagination', ['paginator' => $classes])
    @endif
</div>
@endsection
