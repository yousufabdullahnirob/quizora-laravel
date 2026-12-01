@extends('layouts.app', ['title' => 'Overview'])

@section('content')
<section class="hero mb-3">
    <div class="row-between" style="align-items:flex-end">
        <div>
            <div class="small" style="opacity:.85;font-weight:700">{{ H::day(now()) }}</div>
            <h1>Admin overview</h1>
            <p>{{ $liveQuizzes->count() }} {{ Str::plural('quiz', $liveQuizzes->count()) }} live · {{ $attemptStatus['in_progress'] }} {{ Str::plural('exam', $attemptStatus['in_progress']) }} running right now · {{ $pendingGrading }} waiting for grading</p>
        </div>
        <a class="btn btn-white" href="{{ route('admin.users') }}"><i class="ri-user-add-line"></i> Manage users</a>
    </div>
</section>

@unless ($monitorRunning)
    <div class="alert alert-warn"><i class="ri-error-warning-line"></i><span><b>Server monitor is not running.</b> Start <code>php artisan schedule:work</code> before any exam: it sends reminders, closes exams and protects students from server downtime.</span></div>
@endunless

<div class="grid grid-4 mb-3 stagger">
    <a class="card stat hover" href="{{ route('admin.users', ['role' => 'student']) }}"><div><div class="stat-value" data-stat="students">{{ $users['student'] }}</div><div class="stat-label">Students</div></div></a>
    <a class="card stat hover" href="{{ route('admin.users', ['role' => 'teacher']) }}"><div><div class="stat-value" data-stat="teachers">{{ $users['teacher'] }}</div><div class="stat-label">Teachers · {{ $users['admin'] }} {{ Str::plural('admin', $users['admin']) }}</div></div></a>
    <a class="card stat hover" href="{{ route('admin.classes') }}"><div><div class="stat-value" data-stat="classes">{{ $classCount }}</div><div class="stat-label">Classes</div></div></a>
    <a class="card stat hover" href="{{ route('admin.quizzes') }}"><div><div class="stat-value" data-stat="quizzes">{{ array_sum($quizStatus) }}</div><div class="stat-label">Quizzes · {{ $quizStatus['published'] }} published, {{ $quizStatus['draft'] }} {{ Str::plural('draft', $quizStatus['draft']) }}, {{ $quizStatus['closed'] }} closed</div></div></a>
    <a class="card stat hover" href="{{ route('admin.attempts', ['status' => 'submitted']) }}"><div><div class="stat-value" data-stat="submitted">{{ $attemptStatus['submitted'] }}</div><div class="stat-label">Submissions · average {{ $average }}%</div></div></a>
    <a class="card stat hover" href="{{ route('admin.attempts', ['status' => 'in_progress']) }}"><div><div class="stat-value" data-stat="running">{{ $attemptStatus['in_progress'] }}</div><div class="stat-label">Exams running now</div></div></a>
    <a class="card stat stat-alert hover" href="{{ route('admin.attempts', ['status' => 'cancelled']) }}"><div><div class="stat-value" data-stat="cancelled">{{ $attemptStatus['cancelled'] }}</div><div class="stat-label">Cancelled exams</div></div></a>
    <div class="card stat"><div><div class="stat-value">{{ $newThisWeek }}</div><div class="stat-label">New users this week · {{ $blocked }} blocked</div></div></div>
</div>

<div class="card flush mb-3">
    <div class="card-head" style="padding:1.2rem 1.25rem 0"><h3><i class="ri-broadcast-line"></i> Exams running now</h3><span class="pill pill-live">{{ $attemptStatus['in_progress'] }}</span></div>
    @if ($running->isEmpty())
        <p class="muted small" style="padding:0 1.25rem 1rem">No student is taking an exam at the moment.</p>
    @else
        <div class="table-wrap"><table class="table responsive">
            <thead><tr><th>Student</th><th>Quiz</th><th>Started</th><th>Time left</th><th></th></tr></thead>
            <tbody>
            @foreach ($running as $attempt)
                <tr>
                    <td class="main-cell"><div class="row"><x-avatar :user="$attempt->student" size="sm" /><b>{{ $attempt->student->name }}</b></div></td>
                    <td data-label="Quiz">{{ $attempt->quiz->title }}<div class="tiny muted">{{ $attempt->quiz->schoolClass->name }}</div></td>
                    <td data-label="Started" class="small">{{ H::time($attempt->started_at) }}</td>
                    <td data-label="Time left">@if ($attempt->deadline_at)<span class="pill pill-info" data-countdown-text="{{ H::iso($attempt->deadline_at) }}">{{ H::time($attempt->deadline_at) }}</span>@else<span class="muted">No limit</span>@endif</td>
                    <td data-label=""><a class="btn btn-ghost btn-sm" href="{{ route('admin.attempts.show', $attempt->id) }}">View</a></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    @endif
</div>

<div class="grid grid-2 mb-3">
    <div class="card">
        <div class="card-head"><h3><i class="ri-line-chart-line"></i> Submissions, last 14 days</h3></div>
        <div class="chart-box"><canvas id="submissionChart"></canvas></div>
        @include('partials.line-chart', ['id' => 'submissionChart', 'type' => 'bar', 'label' => 'Submissions', 'data' => $submissionChart, 'scale' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]])
    </div>
    <div class="card">
        <div class="card-head"><h3><i class="ri-bar-chart-2-line"></i> Average score by class</h3></div>
        @if ($classChart->isEmpty())
            <div class="empty"><div class="ei"><i class="ri-bar-chart-box-line"></i></div><h3>No results yet</h3></div>
        @else
            <div class="chart-box"><canvas id="classChart"></canvas></div>
            @include('partials.line-chart', ['id' => 'classChart', 'type' => 'bar', 'label' => 'Average %', 'data' => $classChart])
        @endif
    </div>
</div>

<div class="card flush mb-3">
    <div class="card-head" style="padding:1.2rem 1.25rem 0"><h3><i class="ri-presentation-line"></i> Teachers</h3></div>
    @if ($teachers->isEmpty())
        <p class="muted small" style="padding:0 1.25rem 1rem">No teachers yet.</p>
    @else
        <div class="table-wrap"><table class="table responsive">
            <thead><tr><th>Teacher</th><th>Classes</th><th>Students</th><th>Quizzes</th><th>Submissions</th><th>Average</th></tr></thead>
            <tbody>
            @foreach ($teachers as $row)
                <tr>
                    <td class="main-cell"><a class="row" href="{{ Route::has('profile.show') ? route('profile.show', $row['user']->id) : '#' }}" style="color:inherit"><x-avatar :user="$row['user']" size="sm" /><span><b style="display:block">{{ $row['user']->name }}</b><span class="tiny muted">{{ $row['user']->email }}</span></span></a></td>
                    <td data-label="Classes">{{ $row['classes'] }}</td>
                    <td data-label="Students">{{ $row['students'] }}</td>
                    <td data-label="Quizzes">{{ $row['quizzes'] }}</td>
                    <td data-label="Submissions">{{ $row['submissions'] }}</td>
                    <td data-label="Average">@if ($row['submissions'])<span class="pill pill-{{ H::tone($row['avg']) }}">{{ $row['avg'] }}%</span>@else<span class="muted">—</span>@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    @endif
</div>

<div class="card flush mb-3">
    <div class="card-head" style="padding:1.2rem 1.25rem 0"><h3><i class="ri-team-line"></i> Classes</h3><a class="small bold" href="{{ route('admin.classes') }}">All classes</a></div>
    @if ($classes->isEmpty())
        <p class="muted small" style="padding:0 1.25rem 1rem">No classes yet.</p>
    @else
        <div class="table-wrap"><table class="table responsive">
            <thead><tr><th>Class</th><th>Teacher</th><th>Students</th><th>Quizzes</th><th>Submissions</th><th>Average</th></tr></thead>
            <tbody>
            @foreach ($classes as $row)
                <tr>
                    <td class="main-cell"><a class="bold" href="{{ route('admin.classes.show', $row['class']->id) }}">{{ $row['class']->name }}</a></td>
                    <td data-label="Teacher">{{ $row['class']->teacher->name }}</td>
                    <td data-label="Students">{{ $row['class']->students_count }}</td>
                    <td data-label="Quizzes">{{ $row['quizzes'] }}</td>
                    <td data-label="Submissions">{{ $row['submissions'] }}</td>
                    <td data-label="Average">@if ($row['submissions'])<span class="pill pill-{{ H::tone($row['avg']) }}">{{ $row['avg'] }}%</span>@else<span class="muted">—</span>@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    @endif
</div>

<div class="grid grid-2">
    <div class="card">
        <div class="card-head"><h3><i class="ri-history-line"></i> Recent exam activity</h3><a class="small bold" href="{{ route('admin.attempts') }}">All</a></div>
        @if ($recent->isEmpty())<p class="muted small mb-0">Nothing yet.</p>@endif
        <div class="list">
            @foreach ($recent as $attempt)
                <a class="list-item" href="{{ route('admin.attempts.show', $attempt->id) }}">
                    <x-avatar :user="$attempt->student" size="sm" />
                    <span class="grow"><span class="li-title truncate" style="display:block">{{ $attempt->student->name }}</span><span class="li-sub truncate" style="display:block">{{ $attempt->quiz->title }} · {{ H::ago($attempt->submitted_at ?? $attempt->cancelled_at) }}</span></span>
                    @if ($attempt->status === 'cancelled')<span class="pill pill-danger">Cancelled</span>
                    @elseif ($attempt->needs_grading)<span class="pill pill-warn">To grade</span>
                    @else<span class="pill pill-{{ H::tone($attempt->percent()) }}">{{ $attempt->percent() }}%</span>@endif
                </a>
            @endforeach
        </div>
    </div>
    <div class="card">
        <div class="card-head"><h3><i class="ri-user-add-line"></i> Newest users</h3><a class="small bold" href="{{ route('admin.users') }}">All</a></div>
        <div class="list">
            @foreach ($newUsers as $user)
                <div class="list-item"><x-avatar :user="$user" size="sm" /><span class="grow"><span class="li-title" style="display:block">{{ $user->name }}</span><span class="li-sub">{{ $user->email }} · {{ H::ago($user->created_at) }}</span></span><span class="pill">{{ $user->role }}</span></div>
            @endforeach
        </div>
    </div>
</div>
@endsection
