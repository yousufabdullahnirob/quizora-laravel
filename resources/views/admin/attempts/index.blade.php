@extends('layouts.app', ['title' => 'Exam attempts'])

@section('content')
<div class="page-head"><div><h1>Exam attempts</h1><p>Running, submitted and cancelled exams across the platform.</p></div></div>
<div class="tabs">
    <a href="{{ route('admin.attempts') }}" @class(['active' => $status === ''])>All <span class="n">{{ $counts->sum() }}</span></a>
    @foreach (['in_progress' => 'Running', 'submitted' => 'Submitted', 'cancelled' => 'Cancelled'] as $value => $label)
        <a href="{{ route('admin.attempts', ['status' => $value]) }}" @class(['active' => $status === $value])>{{ $label }} <span class="n">{{ $counts[$value] ?? 0 }}</span></a>
    @endforeach
</div>

<div class="card flush">
    @if ($attempts->isEmpty())
        <div class="empty"><div class="ei"><i class="ri-timer-line"></i></div><h3>No attempts here</h3></div>
    @else
    <div class="table-wrap"><table class="table responsive">
        <thead><tr><th>Student</th><th>Quiz</th><th>Teacher</th><th>Started</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @foreach ($attempts as $attempt)
            <tr>
                <td class="main-cell"><div class="row"><x-avatar :user="$attempt->student" size="sm" /><span><b style="display:block">{{ $attempt->student->name }}</b><span class="tiny muted">attempt {{ $attempt->attempt_number }}</span></span></div></td>
                <td data-label="Quiz">{{ $attempt->quiz->title }}<div class="tiny muted">{{ $attempt->quiz->schoolClass->name }}</div></td>
                <td data-label="Teacher">{{ $attempt->quiz->teacher->name }}</td>
                <td data-label="Started" class="small">{{ H::date($attempt->started_at) }}</td>
                <td data-label="Status">
                    @if ($attempt->status === 'in_progress')<span class="pill pill-info">Running</span>
                    @elseif ($attempt->status === 'cancelled')<span class="pill pill-danger" title="{{ \App\Models\Attempt::reasonText($attempt->cancel_reason) }}">Cancelled</span>
                    @elseif ($attempt->needs_grading)<span class="pill pill-warn">To grade</span>
                    @else<span class="pill pill-{{ H::tone($attempt->percent()) }}">{{ H::score($attempt->score) }}/{{ H::score($attempt->max_score) }} · {{ $attempt->percent() }}%</span>@endif
                    @if ($attempt->is_late)<span class="pill pill-late">Late</span>@endif
                </td>
                <td data-label=""><a class="btn btn-ghost btn-sm" href="{{ route('admin.attempts.show', $attempt->id) }}">View</a></td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @include('partials.pagination', ['paginator' => $attempts])
    @endif
</div>
@endsection
