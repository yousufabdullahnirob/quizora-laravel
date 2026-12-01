@extends('layouts.app', ['title' => 'Grading queue'])

@section('content')
<div class="page-head"><div><h1>Grading queue</h1><p>Short answers without a model answer wait here for your grade. Oldest first.</p></div></div>

@if ($pending->isEmpty())
    <div class="card"><div class="empty"><div class="ei"><i class="ri-checkbox-circle-line"></i></div><h3>All caught up</h3><p>Nothing is waiting to be graded.</p></div></div>
@else
    <div class="card flush"><div class="list" style="padding:0 1.25rem">
        @foreach ($pending as $attempt)
            <a class="list-item" href="{{ route('teacher.attempts.show', $attempt->id) }}">
                <x-avatar :user="$attempt->student" />
                <span class="grow"><span class="li-title" style="display:block">{{ $attempt->student->name }}</span><span class="li-sub">{{ $attempt->quiz->title }} · {{ $attempt->quiz->schoolClass->name }} · submitted {{ H::ago($attempt->submitted_at) }}</span></span>
                <span class="btn btn-primary btn-sm">Grade <i class="ri-arrow-right-line"></i></span>
            </a>
        @endforeach
    </div></div>
@endif
@endsection
