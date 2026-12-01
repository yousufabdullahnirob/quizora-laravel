@extends('layouts.app', ['title' => $isSelf ? 'My profile' : $profile->name])

@section('content')
@php
    $showPrivate = $isSelf || ! $viewer->isStudent();
    $roleIcon = ['admin' => 'shield-user', 'teacher' => 'presentation', 'student' => 'graduation-cap'][$profile->role];
@endphp
<section class="card profile-card mb-3">
    <div class="profile-cover"><div class="pattern"></div></div>
    <div class="profile-main">
        <x-avatar :user="$profile" size="xl" class="ring" />
        <div class="info">
            <div class="row wrap" style="gap:.5rem"><h1>{{ $profile->name }}</h1><span class="pill pill-primary"><i class="ri-{{ $roleIcon }}-line"></i> {{ ucfirst($profile->role) }}</span>@if ($profile->is_blocked)<span class="pill pill-danger">Blocked</span>@endif</div>
            @if ($profile->bio)<p class="mb-0 mt-1" style="max-width:640px">{{ $profile->bio }}</p>@endif
            <div class="profile-tags">
                @if ($showPrivate)<span><i class="ri-mail-line"></i> {{ $profile->email }}</span>@endif
                @if ($profile->roll_no)<span><i class="ri-hashtag"></i> Roll {{ $profile->roll_no }}</span>@endif
                @if ($profile->department)<span><i class="ri-book-open-line"></i> {{ $profile->department }}</span>@endif
                @if ($profile->institution)<span><i class="ri-building-line"></i> {{ $profile->institution }}</span>@endif
                @if ($showPrivate && $profile->phone)<span><i class="ri-phone-line"></i> {{ $profile->phone }}</span>@endif
                <span><i class="ri-calendar-line"></i> Joined {{ H::day($profile->created_at) }}</span>
                @if ($showPrivate && $profile->last_login)<span><i class="ri-pulse-line"></i> Active {{ H::ago($profile->last_login) }}</span>@endif
            </div>
        </div>
        <div class="row wrap no-print">
            @if ($isSelf)
                <a class="btn btn-primary" href="{{ route('settings') }}"><i class="ri-edit-line"></i> Edit profile</a>
            @elseif ($viewer->isAdmin())
                <form method="post" action="{{ route('admin.users.password', $profile->id) }}" data-confirm="Set a temporary password for {{ $profile->name }}?">@csrf<button class="btn btn-ghost"><i class="ri-key-2-line"></i> Reset password</button></form>
                <form method="post" action="{{ route('admin.users.block', $profile->id) }}">@csrf<button class="btn {{ $profile->is_blocked ? 'btn-primary' : 'btn-danger' }}"><i class="ri-{{ $profile->is_blocked ? 'checkbox-circle' : 'forbid' }}-line"></i> {{ $profile->is_blocked ? 'Unblock' : 'Block' }}</button></form>
            @endif
        </div>
    </div>
    @if ($stats)
    <div class="profile-stats">
        @if ($profile->isStudent())
            <div><b>{{ $stats['submitted'] }}</b><span>Quizzes done</span></div>
            <div><b class="grad-text">{{ $stats['avg'] }}%</b><span>Average</span></div>
            <div><b>{{ $stats['best'] }}%</b><span>Best score</span></div>
            <div><b>{{ $stats['passed'] }}</b><span>Passed</span></div>
            <div><b>{{ $stats['classes'] }}</b><span>Classes</span></div>
        @else
            <div><b>{{ $stats['classes'] }}</b><span>Classes</span></div>
            <div><b>{{ $stats['students'] }}</b><span>Students</span></div>
            <div><b>{{ $stats['quizzes'] }}</b><span>Quizzes</span></div>
            <div><b>{{ $stats['submissions'] }}</b><span>Submissions</span></div>
            <div><b class="grad-text">{{ $stats['avg'] }}%</b><span>Class average</span></div>
        @endif
    </div>
    @endif
</section>

@if ($profile->isStudent())
    <div class="grid grid-2 mb-3" style="align-items:start">
        <div class="card">
            <div class="card-head"><h3><i class="ri-line-chart-line"></i> Performance</h3></div>
            @if ($stats['chart'])
                <div class="chart-box"><canvas id="perfChart"></canvas></div>
                @include('partials.line-chart', ['id' => 'perfChart', 'data' => $stats['chart']])
            @else
                <div class="empty"><div class="ei"><i class="ri-line-chart-line"></i></div><p class="mb-0">No graded quizzes yet.</p></div>
            @endif
        </div>
        <div class="card">
            <div class="card-head"><h3><i class="ri-award-line"></i> Badges</h3><span class="pill pill-primary">{{ collect($stats['badges'])->where('earned', true)->count() }}/{{ count($stats['badges']) }}</span></div>
            <div class="badges">
                @foreach ($stats['badges'] as $badge)
                    <div @class(['badge-item', 'locked' => ! $badge['earned']]) title="{{ $badge['desc'] }}"><div class="bi"><i class="{{ $badge['icon'] }}"></i></div><div class="bn">{{ $badge['name'] }}</div><div class="bd">{{ $badge['desc'] }}</div></div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="grid" style="grid-template-columns:minmax(0,1fr) minmax(0,2fr);align-items:start" id="profLayout">
        <div class="card">
            <div class="card-head"><h3><i class="ri-team-line"></i> Classes</h3></div>
            @if ($classes->isEmpty())<p class="muted small mb-0">Not in any class yet.</p>@endif
            <div class="list">
                @foreach ($classes as $class)
                    <a class="list-item c-{{ $class->color }}" href="{{ route($viewer->role.'.classes.show', $class->id) }}">
                        <span class="li-icon"><i class="ri-book-2-line"></i></span>
                        <span class="grow"><span class="li-title truncate" style="display:block">{{ $class->name }}</span><span class="li-sub">{{ $class->teacher->name }}</span></span>
                    </a>
                @endforeach
            </div>
        </div>
        <div class="card flush">
            <div class="card-head" style="padding:1.2rem 1.25rem 0"><h3><i class="ri-history-line"></i> Quiz history</h3><span class="small muted">{{ $stats['attempts']->count() }} attempts</span></div>
            @if ($stats['attempts']->isEmpty())
                <p class="muted small" style="padding:0 1.25rem 1.25rem">No submissions yet.</p>
            @else
            <div class="table-wrap"><table class="table responsive">
                <thead><tr><th>Quiz</th><th>Score</th><th>Submitted</th><th></th></tr></thead>
                <tbody>
                @foreach ($stats['attempts']->take(30) as $attempt)
                    <tr>
                        <td class="main-cell"><b style="display:block">{{ $attempt->quiz->title }}</b><span class="tiny muted">{{ $attempt->quiz->schoolClass->name }}{{ $attempt->is_late ? ' · late' : '' }}</span></td>
                        <td data-label="Score">@if ($attempt->needs_grading)<span class="pill pill-warn">Being graded</span>@elseif (! $viewer->isStudent() || $attempt->visible)<span class="pill pill-{{ H::tone($attempt->percent()) }}">{{ H::score($attempt->score) }}/{{ H::score($attempt->max_score) }} · {{ $attempt->percent() }}%</span>@else<span class="pill"><i class="ri-eye-off-line"></i> Hidden</span>@endif</td>
                        <td data-label="Submitted" class="small">{{ H::date($attempt->submitted_at) }}</td>
                        <td data-label="">@if (! $viewer->isStudent() || $isSelf)<a class="btn btn-ghost btn-sm" href="{{ route($viewer->role.'.attempts.show', $attempt->id) }}">{{ $isSelf ? 'Review' : 'Open' }}</a>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            @endif
        </div>
    </div>
    <style>@media (max-width: 960px) { #profLayout { grid-template-columns: minmax(0, 1fr) !important; } }</style>
@elseif ($profile->isTeacher())
    <div class="grid grid-2" style="align-items:start">
        <div class="card">
            <div class="card-head"><h3><i class="ri-team-line"></i> Classes</h3></div>
            @if ($classes->isEmpty())<p class="muted small mb-0">No classes yet.</p>@endif
            <div class="list">
                @foreach ($classes as $class)
                    <a class="list-item c-{{ $class->color }}" href="{{ $isSelf ? route('teacher.classes.show', $class->id) : ($viewer->isAdmin() ? route('admin.classes.show', $class->id) : '#') }}">
                        <span class="li-icon"><i class="ri-book-2-line"></i></span>
                        <span class="grow"><span class="li-title truncate" style="display:block">{{ $class->name }}</span><span class="li-sub">{{ $class->subject ?: 'General' }} · {{ $class->students_count }} students</span></span>
                        @if ($isSelf)<span class="code-chip">{{ $class->join_code }}</span>@endif
                    </a>
                @endforeach
            </div>
        </div>
        <div class="card">
            <div class="card-head"><h3><i class="ri-bar-chart-2-line"></i> Recent quiz averages</h3></div>
            @if ($stats['chart'])
                <div class="chart-box"><canvas id="perfChart"></canvas></div>
                @include('partials.line-chart', ['id' => 'perfChart', 'type' => 'bar', 'data' => $stats['chart']])
            @else
                <p class="muted small mb-0">No results yet.</p>
            @endif
            @if ($recentQuizzes->isNotEmpty())
                <hr>
                <div class="list">
                    @foreach ($recentQuizzes as $quiz)
                        <div class="list-item"><span class="grow"><span class="li-title truncate" style="display:block">{{ $quiz->title }}</span><span class="li-sub">{{ $quiz->schoolClass->name }}</span></span><x-state-pill :state="$quiz->state()" /></div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
@endif
@endsection
