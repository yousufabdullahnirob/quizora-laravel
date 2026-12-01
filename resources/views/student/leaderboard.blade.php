@extends('layouts.app', ['title' => 'Leaderboard'])

@section('content')
<div class="page-head"><div><h1>Leaderboard</h1><p>Ranked by average score (your best attempt on each quiz).</p></div></div>

@if ($classes->isEmpty())
    <div class="card"><div class="empty"><div class="ei"><i class="ri-trophy-line"></i></div><h3>Join a class first</h3><p>Leaderboards are per class.</p><a class="btn btn-primary" href="{{ route('student.classes') }}">Join a class</a></div></div>
@else
    <div class="tabs">
        @foreach ($classes as $class)<a href="?class={{ $class->id }}" @class(['active' => $selected->id === $class->id])>{{ $class->name }}</a>@endforeach
    </div>
    @php($ranked = $board->whereNotNull('rank')->values())
    @if ($me && $me['rank'])
        <div class="alert alert-info"><i class="ri-user-star-line"></i><span>You're <b>#{{ $me['rank'] }}</b> of {{ $ranked->count() }} in {{ $selected->name }} with an average of <b>{{ $me['avg'] }}%</b> over {{ $me['quizzes'] }} {{ Str::plural('quiz', $me['quizzes']) }}.</span></div>
    @endif
    @if ($ranked->isEmpty())
        <div class="card"><div class="empty"><div class="ei"><i class="ri-trophy-line"></i></div><h3>No rankings yet</h3><p>Rankings appear once quiz results are released.</p></div></div>
    @else
        @if ($ranked->count() >= 3)
            <div class="podium">
                @foreach ([[1, 2], [0, 1], [2, 3]] as [$index, $place])
                    @php($row = $ranked[$index])
                    <div @class(['pd', 'first' => $place === 1])>
                        <span class="medal m{{ $place }}">{{ $place }}</span>
                        <x-avatar :user="$row['user']" :size="$place === 1 ? 'lg' : ''" class="ring" />
                        <div class="bold truncate">{{ $row['user']->name }}</div>
                        <div style="font-size:1.4rem;font-weight:800">{{ $row['avg'] }}%</div>
                        <div class="tiny muted">{{ $row['quizzes'] }} quizzes</div>
                    </div>
                @endforeach
            </div>
        @endif
        <div class="card flush"><div class="list" style="padding:.5rem 1rem">
            @foreach ($board as $row)
                <div @class(['list-item', 'me-row' => $row['user']->id === $user->id]) style="border-radius:12px;padding:.7rem">
                    <span class="rank-num" @if ($row['rank'] && $row['rank'] <= 3) style="background:var(--grad);color:#fff" @endif>{{ $row['rank'] ?? '–' }}</span>
                    <x-avatar :user="$row['user']" size="sm" />
                    <span class="grow"><span class="li-title" style="display:block">{{ $row['user']->name }}{{ $row['user']->id === $user->id ? ' (you)' : '' }}</span><span class="li-sub">{{ $row['quizzes'] }} {{ Str::plural('quiz', $row['quizzes']) }} · {{ H::score($row['points']) }} pts</span></span>
                    <div style="width:min(160px,30vw)" class="row"><div class="progress grow {{ H::tone($row['avg']) }}"><span style="width:{{ $row['avg'] }}%"></span></div><b class="small">{{ $row['avg'] }}%</b></div>
                </div>
            @endforeach
        </div></div>
    @endif
@endif
@endsection
