@extends('layouts.app', ['title' => 'My classes'])

@section('content')
<div class="page-head"><div><h1>My classes</h1><p>Join a class with the code your teacher gives you.</p></div></div>

<form class="hero mb-3" method="post" action="{{ route('student.classes.join') }}">
    @csrf
    <div class="row wrap" style="gap:1rem">
        <div class="grow" style="min-width:220px">
            <h3 style="margin-bottom:.2rem"><i class="ri-key-2-line"></i> Join a class</h3>
            <p class="small mb-0" style="opacity:.85">Enter the 6-character join code.</p>
        </div>
        <input name="code" placeholder="ABC123" maxlength="12" required autocomplete="off" style="max-width:200px;text-transform:uppercase;letter-spacing:.25em;font-weight:800;text-align:center;font-size:1.15rem">
        <button class="btn btn-white" type="submit"><i class="ri-login-box-line"></i> Join</button>
    </div>
</form>

@if ($classes->isEmpty())
    <div class="card"><div class="empty"><div class="ei"><i class="ri-team-line"></i></div><h3>You haven't joined any classes</h3><p>Ask your teacher for the class code and enter it above.</p></div></div>
@else
    <div class="grid grid-auto stagger">
        @foreach ($classes as $class)
            <a class="card class-card hover c-{{ $class->color }}" href="{{ route('student.classes.show', $class->id) }}">
                <div class="cc-top"><div class="cc-title">{{ $class->name }}</div><div class="cc-sub">{{ $class->subject ?: 'General' }}</div></div>
                <div class="cc-body">
                    <span class="row" style="gap:.5rem"><x-avatar :user="$class->teacher" size="xs" /><span class="small bold">{{ $class->teacher->name }}</span></span>
                    <span class="small muted">{{ $class->quizzes_count }} quizzes · {{ $class->students_count }} students</span>
                </div>
            </a>
        @endforeach
    </div>
@endif
@endsection
