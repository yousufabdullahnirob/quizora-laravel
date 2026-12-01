@extends('layouts.app', ['title' => 'Classes'])

@section('content')
<div class="page-head">
    <div><h1>Classes</h1><p>Students join a class with its code. Quizzes are visible only to that class.</p></div>
    <button class="btn btn-primary" type="button" data-toggle-target="#newClass"><i class="ri-add-line"></i> New class</button>
</div>

<div @class(['card mb-3', 'hidden' => $classes->isNotEmpty() && ! $errors->any()]) id="newClass">
    <div class="card-head"><h3><i class="ri-team-line"></i> Create a class</h3></div>
    <form method="post" action="{{ route('teacher.classes.store') }}">
        @csrf
        <div class="grid grid-2" style="gap:0 1rem">
            <div class="field"><label>Class name</label><input name="name" value="{{ old('name') }}" placeholder="e.g. HSC Physics — Batch A" required maxlength="120"></div>
            <div class="field"><label>Subject</label><input name="subject" value="{{ old('subject') }}" placeholder="e.g. Physics" maxlength="120"></div>
        </div>
        <div class="field"><label>Description <span class="muted">(optional)</span></label><textarea name="description" rows="2" placeholder="What is this class about?">{{ old('description') }}</textarea></div>
        <div class="field">
            <label>Colour</label>
            <div class="color-pick">
                @foreach (H::CLASS_COLORS as $color)
                    <input type="radio" name="color" id="col-{{ $color }}" value="{{ $color }}" @checked($loop->first)><label for="col-{{ $color }}" class="c-{{ $color }}" title="{{ $color }}"></label>
                @endforeach
            </div>
        </div>
        <button class="btn btn-primary" type="submit"><i class="ri-check-line"></i> Create class</button>
    </form>
</div>

@if ($classes->isEmpty())
    <div class="card"><div class="empty"><div class="ei"><i class="ri-team-line"></i></div><h3>No classes yet</h3><p>Create your first class above, then share its join code with students.</p></div></div>
@else
    <div class="grid grid-auto stagger">
        @foreach ($classes as $class)
            <a class="card class-card hover c-{{ $class->color }}" href="{{ route('teacher.classes.show', $class->id) }}">
                <div class="cc-top"><div class="cc-title">{{ $class->name }}</div><div class="cc-sub">{{ $class->subject ?: 'General' }}</div></div>
                <div class="cc-body">
                    <span class="small muted"><i class="ri-user-3-line"></i> {{ $class->students_count }} students · <i class="ri-file-list-3-line"></i> {{ $class->quizzes_count }} quizzes</span>
                    <span class="code-chip">{{ $class->join_code }}</span>
                </div>
            </a>
        @endforeach
    </div>
@endif
@endsection
