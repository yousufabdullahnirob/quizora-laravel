@extends('layouts.app', ['title' => $class->name])

@section('content')
<div class="breadcrumb"><a href="{{ route('teacher.classes') }}">Classes</a><i class="ri-arrow-right-s-line"></i><span>{{ $class->name }}</span></div>

<section class="card class-card c-{{ $class->color }} mb-3" style="overflow:hidden">
    <div class="cc-top" style="padding:1.6rem 1.6rem 2rem">
        <div class="row-between">
            <div>
                <div class="cc-title" style="font-size:1.5rem">{{ $class->name }}</div>
                <div class="cc-sub">{{ $class->subject ?: 'General' }} · {{ $members->count() }} students · {{ $quizzes->count() }} quizzes</div>
            </div>
            <a class="btn btn-light" href="{{ route('teacher.quizzes.create', ['class' => $class->id]) }}" style="position:relative;z-index:1"><i class="ri-add-line"></i> New quiz</a>
        </div>
        @if ($class->description)<p class="mt-2 mb-0" style="opacity:.9;position:relative;z-index:1">{{ $class->description }}</p>@endif
    </div>
    <div class="cc-body" style="padding:1.1rem 1.6rem">
        <div>
            <div class="small muted bold">JOIN CODE</div>
            <div class="row mt-1"><span class="code-chip code-big" id="joinCode">{{ $class->join_code }}</span>
                <button class="btn btn-ghost btn-icon" type="button" data-copy="{{ $class->join_code }}" title="Copy code"><i class="ri-file-copy-line"></i></button>
            </div>
        </div>
        <div class="row wrap">
            <form method="post" action="{{ route('teacher.classes.code', $class->id) }}" data-confirm="Generate a new code? The old code will stop working.">@csrf<button class="btn btn-ghost btn-sm"><i class="ri-refresh-line"></i> New code</button></form>
            <button class="btn btn-ghost btn-sm" type="button" data-toggle-target="#editClass"><i class="ri-edit-line"></i> Edit</button>
        </div>
    </div>
</section>

<div class="card mb-3 hidden" id="editClass">
    <div class="card-head"><h3><i class="ri-edit-line"></i> Edit class</h3></div>
    <form method="post" action="{{ route('teacher.classes.update', $class->id) }}">
        @csrf
        <div class="grid grid-2" style="gap:0 1rem">
            <div class="field"><label>Name</label><input name="name" value="{{ $class->name }}" required></div>
            <div class="field"><label>Subject</label><input name="subject" value="{{ $class->subject }}"></div>
        </div>
        <div class="field"><label>Description</label><textarea name="description" rows="2">{{ $class->description }}</textarea></div>
        <div class="field"><label>Colour</label><div class="color-pick">
            @foreach (H::CLASS_COLORS as $color)<input type="radio" name="color" id="ec-{{ $color }}" value="{{ $color }}" @checked($class->color === $color)><label for="ec-{{ $color }}" class="c-{{ $color }}"></label>@endforeach
        </div></div>
        <button class="btn btn-primary" type="submit"><i class="ri-save-line"></i> Save</button>
    </form>
    <hr>
    <form method="post" action="{{ route('teacher.classes.destroy', $class->id) }}" data-confirm="Delete this class? All its quizzes and results will be deleted permanently.">
        @csrf<button class="btn btn-danger btn-sm"><i class="ri-delete-bin-line"></i> Delete class</button>
    </form>
</div>

<div class="grid grid-2 mb-3" style="align-items:start">
    <div class="card flush" id="members">
        <div class="card-head" style="padding:1.2rem 1.25rem 0"><h3><i class="ri-user-3-line"></i> Students ({{ $members->count() }})</h3>
            <button class="btn btn-ghost btn-sm" type="button" data-toggle-target="#addMembers"><i class="ri-user-add-line"></i> Add</button></div>
        <form class="hidden" id="addMembers" method="post" action="{{ route('teacher.classes.members.add', $class->id) }}" style="padding:0 1.25rem 1rem">
            @csrf
            <div class="field mb-1"><textarea name="emails" rows="2" placeholder="Student emails, separated by commas or new lines"></textarea></div>
            <button class="btn btn-primary btn-sm"><i class="ri-user-add-line"></i> Add students</button>
            <span class="hint">Students must already have an account. They can also join themselves with the code.</span>
        </form>
        @if ($members->isEmpty())
            <div class="empty"><div class="ei"><i class="ri-user-add-line"></i></div><h3>No students yet</h3><p>Share the join code <b>{{ $class->join_code }}</b> with your students.</p></div>
        @else
            <div class="table-wrap">
                <table class="table responsive">
                    <thead><tr><th>Student</th><th>Done</th><th>Avg</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($members as $member)
                        @php($row = $progress->get($member->id, ['done' => 0, 'avg' => null]))
                        <tr>
                            <td class="main-cell"><a class="row" href="{{ Route::has('profile.show') ? route('profile.show', $member->id) : '#' }}" style="color:inherit">
                                <x-avatar :user="$member" size="sm" />
                                <span class="grow"><span class="bold" style="display:block">{{ $member->name }} @if ($member->is_blocked)<span class="pill pill-danger">Blocked</span>@endif</span><span class="tiny muted">{{ $member->roll_no ? 'Roll '.$member->roll_no.' · ' : '' }}{{ $member->email }}</span></span>
                            </a></td>
                            <td data-label="Quizzes done">{{ $row['done'] }}/{{ $quizzes->where('status', '!=', 'draft')->count() }}</td>
                            <td data-label="Average">@if ($row['avg'] === null)<span class="muted">—</span>@else<span class="pill pill-{{ H::tone($row['avg']) }}">{{ $row['avg'] }}%</span>@endif</td>
                            <td data-label=""><form method="post" action="{{ route('teacher.classes.members.remove', [$class->id, $member->id]) }}" data-confirm="Remove {{ $member->name }} from this class?">@csrf<button class="btn btn-ghost btn-sm btn-icon" title="Remove from class"><i class="ri-user-unfollow-line"></i></button></form></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="stack">
        <div class="card">
            <div class="card-head"><h3><i class="ri-megaphone-line"></i> Announcements</h3></div>
            <form method="post" action="{{ route('teacher.classes.announce', $class->id) }}" class="mb-2">
                @csrf
                <div class="field mb-1"><input name="title" placeholder="Title — e.g. Quiz 3 moved to Friday" maxlength="200" required></div>
                <div class="field mb-1"><textarea name="body" rows="2" placeholder="Details (optional)"></textarea></div>
                <button class="btn btn-primary btn-sm"><i class="ri-send-plane-line"></i> Post &amp; notify</button>
            </form>
            <div class="list">
                @forelse ($announcements as $announcement)
                    <div class="list-item" style="align-items:flex-start">
                        <span class="li-icon" style="--c:#a82d5c"><i class="ri-megaphone-line"></i></span>
                        <div class="grow"><div class="li-title">{{ $announcement->title }}</div>@if ($announcement->body)<div class="small" style="white-space:pre-wrap">{{ $announcement->body }}</div>@endif<div class="tiny muted">{{ H::ago($announcement->created_at) }}</div></div>
                        <form method="post" action="{{ route('teacher.classes.announcements.destroy', [$class->id, $announcement->id]) }}" data-confirm="Delete this announcement?">@csrf<button class="btn btn-ghost btn-sm btn-icon"><i class="ri-delete-bin-line"></i></button></form>
                    </div>
                @empty
                    <p class="muted small mb-0">No announcements yet.</p>
                @endforelse
            </div>
        </div>

        <div class="card">
            <div class="card-head"><h3><i class="ri-file-list-3-line"></i> Quizzes</h3><a class="small bold" href="{{ route('teacher.quizzes.create', ['class' => $class->id]) }}">+ New</a></div>
            <div class="list">
                @forelse ($quizzes as $quiz)
                    <a class="list-item" href="{{ $quiz->status === 'draft' || ! Route::has('teacher.quizzes.results') ? route('teacher.quizzes.questions', $quiz->id) : route('teacher.quizzes.results', $quiz->id) }}">
                        <span class="grow"><span class="li-title truncate" style="display:block">{{ $quiz->title }}</span><span class="li-sub">{{ $quiz->submitted_count }}/{{ $members->count() }} submitted{{ $quiz->time_limit_minutes ? ' · '.$quiz->time_limit_minutes.' min' : '' }}</span></span>
                        <x-state-pill :state="$quiz->state()" />
                    </a>
                @empty
                    <p class="muted small mb-0">No quizzes in this class yet.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
