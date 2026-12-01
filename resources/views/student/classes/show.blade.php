@extends('layouts.app', ['title' => $class->name])

@section('content')
<div class="breadcrumb"><a href="{{ route('student.classes') }}">Classes</a><i class="ri-arrow-right-s-line"></i><span>{{ $class->name }}</span></div>

<section class="card class-card c-{{ $class->color }} mb-3">
    <div class="cc-top" style="padding:1.6rem 1.6rem 2rem">
        <div class="cc-title" style="font-size:1.5rem">{{ $class->name }}</div>
        <div class="cc-sub">{{ $class->subject ?: 'General' }}</div>
        @if ($class->description)<p class="mt-2 mb-0" style="opacity:.9;position:relative;z-index:1">{{ $class->description }}</p>@endif
    </div>
    <div class="cc-body" style="padding:1rem 1.6rem">
        <a class="row" href="{{ Route::has('profile.show') ? route('profile.show', $class->teacher_id) : '#' }}" style="color:inherit"><x-avatar :user="$class->teacher" size="sm" /><span><b style="display:block">{{ $class->teacher->name }}</b><span class="tiny muted">Teacher{{ $class->teacher->department ? ' · '.$class->teacher->department : '' }}</span></span></a>
        <div class="row">
            @if ($me && $me['rank'])<span class="pill pill-primary"><i class="ri-trophy-line"></i> Your rank #{{ $me['rank'] }}</span>@endif
            <form method="post" action="{{ route('student.classes.leave', $class->id) }}" data-confirm="Leave this class? You can rejoin with the code.">@csrf<button class="btn btn-ghost btn-sm"><i class="ri-logout-box-r-line"></i> Leave</button></form>
        </div>
    </div>
</section>

<div class="grid" style="grid-template-columns:minmax(0,1.5fr) minmax(0,1fr);align-items:start" id="clsLayout">
    <div class="stack">
        <h2 class="mb-0">Quizzes</h2>
        @if ($quizzes->isEmpty())<div class="card"><p class="muted mb-0">No quizzes in this class yet.</p></div>@endif
        <div class="grid grid-2">@foreach ($quizzes as $quiz) @include('student.quizzes.card') @endforeach</div>
    </div>
    <div class="stack">
        <div class="card">
            <div class="card-head"><h3><i class="ri-trophy-line"></i> Top students</h3><a class="small bold" href="{{ route('student.leaderboard', ['class' => $class->id]) }}">Full board</a></div>
            @if ($board->isEmpty())<p class="muted small mb-0">Rankings appear once results are out.</p>@endif
            <div class="list">
                @foreach ($board as $row)
                    <div @class(['list-item', 'me-row' => $row['user']->id === auth()->id()]) style="border-radius:12px;padding:.6rem">
                        <span class="rank-num">{{ $row['rank'] }}</span><x-avatar :user="$row['user']" size="sm" />
                        <span class="grow"><span class="li-title" style="display:block">{{ $row['user']->name }}{{ $row['user']->id === auth()->id() ? ' (you)' : '' }}</span><span class="li-sub">{{ $row['quizzes'] }} quizzes</span></span>
                        <b>{{ $row['avg'] }}%</b>
                    </div>
                @endforeach
            </div>
        </div>
        <div class="card">
            <div class="card-head"><h3><i class="ri-megaphone-line"></i> Announcements</h3></div>
            @if ($announcements->isEmpty())<p class="muted small mb-0">No announcements yet.</p>@endif
            <div class="list">
                @foreach ($announcements as $announcement)
                    <div class="list-item" style="align-items:flex-start"><span class="li-icon" style="--c:#a82d5c"><i class="ri-megaphone-line"></i></span>
                        <div class="grow"><div class="li-title">{{ $announcement->title }}</div>@if ($announcement->body)<div class="small" style="white-space:pre-wrap">{{ $announcement->body }}</div>@endif<div class="tiny muted">{{ H::ago($announcement->created_at) }}</div></div></div>
                @endforeach
            </div>
        </div>
    </div>
</div>
<style>@media (max-width: 960px) { #clsLayout { grid-template-columns: minmax(0, 1fr) !important; } }</style>
@endsection
