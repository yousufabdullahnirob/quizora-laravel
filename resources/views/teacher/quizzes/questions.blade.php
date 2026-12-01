@extends('layouts.app', ['title' => $quiz->title])

@section('content')
@php($state = $quiz->state())
<div class="breadcrumb"><a href="{{ route('teacher.quizzes') }}">Quizzes</a><i class="ri-arrow-right-s-line"></i><a href="{{ route('teacher.classes.show', $quiz->class_id) }}">{{ $quiz->schoolClass->name }}</a><i class="ri-arrow-right-s-line"></i><span>{{ $quiz->title }}</span></div>

<div class="page-head">
    <div>
        <div class="row wrap mb-1"><x-state-pill :state="$state" /><span class="pill"><i class="ri-eye-line"></i> Results: {{ ['immediately' => 'instantly', 'after_deadline' => 'after deadline', 'manual' => 'when released'][$quiz->show_results] }}</span></div>
        <h1>{{ $quiz->title }}</h1>
        <p>{{ $state['label'] }}</p>
    </div>
    <div class="row wrap">
        <a class="btn btn-light" href="{{ route('teacher.quizzes.ai', $quiz->id) }}"><i class="ri-quill-pen-line"></i> AI helper</a>
        <a class="btn btn-ghost" href="{{ route('teacher.quizzes.edit', $quiz->id) }}"><i class="ri-settings-4-line"></i> Settings</a>
        @if (Route::has('teacher.quizzes.results'))<a class="btn btn-ghost" href="{{ route('teacher.quizzes.results', $quiz->id) }}"><i class="ri-bar-chart-box-line"></i> Results</a>@endif
        @if ($quiz->status === 'draft')
            <form method="post" action="{{ route('teacher.quizzes.status', $quiz->id) }}">@csrf<input type="hidden" name="action" value="publish"><button class="btn btn-primary"><i class="ri-rocket-line"></i> Publish</button></form>
        @elseif ($quiz->status === 'published')
            <form method="post" action="{{ route('teacher.quizzes.status', $quiz->id) }}" data-confirm="Close this quiz? Students won't be able to start new attempts.">@csrf<input type="hidden" name="action" value="close"><button class="btn btn-danger"><i class="ri-lock-line"></i> Close</button></form>
        @else
            <form method="post" action="{{ route('teacher.quizzes.status', $quiz->id) }}">@csrf<input type="hidden" name="action" value="reopen"><button class="btn btn-primary"><i class="ri-lock-unlock-line"></i> Reopen</button></form>
        @endif
        <div class="dropdown" data-dropdown>
            <button class="btn btn-ghost btn-icon" type="button" data-dropdown-toggle aria-label="More"><i class="ri-more-2-fill"></i></button>
            <div class="dropdown-panel" style="width:220px"><div class="menu-list">
                <form method="post" action="{{ route('teacher.quizzes.duplicate', $quiz->id) }}">@csrf<button><i class="ri-file-copy-line"></i> Duplicate quiz</button></form>
                @if ($quiz->status !== 'draft')<form method="post" action="{{ route('teacher.quizzes.status', $quiz->id) }}" data-confirm="Move back to drafts? Students won't see it.">@csrf<input type="hidden" name="action" value="draft"><button><i class="ri-draft-line"></i> Move to drafts</button></form>@endif
                <form method="post" action="{{ route('teacher.quizzes.destroy', $quiz->id) }}" data-confirm="Delete this quiz and all its results permanently?">@csrf<button style="color:var(--danger)"><i class="ri-delete-bin-line"></i> Delete quiz</button></form>
            </div></div>
        </div>
    </div>
</div>

<div class="grid grid-4 mb-3">
    <div class="card stat"><div><div class="stat-value">{{ $questions->count() }}</div><div class="stat-label">Questions</div></div></div>
    <div class="card stat"><div><div class="stat-value">{{ H::score($questions->sum('points')) }}</div><div class="stat-label">Total points</div></div></div>
    <div class="card stat"><div><div class="stat-value">{{ $quiz->time_limit_minutes ? $quiz->time_limit_minutes.'m' : '∞' }}</div><div class="stat-label">Time limit</div></div></div>
    <div class="card stat"><div><div class="stat-value">{{ $quiz->max_attempts ?: '∞' }}</div><div class="stat-label">Attempts</div></div></div>
</div>

@if ($hasAttempts)<div class="alert alert-warn"><i class="ri-information-line"></i><span>Students have already attempted this quiz. Editing a question re-grades existing answers automatically (except answers you graded by hand).</span></div>@endif

<div class="grid" style="grid-template-columns:minmax(0,1.25fr) minmax(0,1fr);align-items:start" id="qLayout">
    <div class="stack">
        @if ($questions->isEmpty())
            <div class="card"><div class="empty"><div class="ei"><i class="ri-questionnaire-line"></i></div><h3>No questions yet</h3><p>Add questions using the form, or paste many at once with Bulk import.</p></div></div>
        @endif
        @foreach ($questions as $question)
            <div class="card q-item" id="q{{ $question->id }}">
                <div class="row-between mb-1">
                    <div class="row wrap" style="gap:.4rem"><span class="pill pill-primary">Q{{ $loop->iteration }}</span><span class="pill">{{ \App\Models\Question::TYPES[$question->type] }}</span><span class="pill"><i class="ri-star-line"></i> {{ H::score($question->points) }} pt{{ $question->points == 1 ? '' : 's' }}</span></div>
                    <div class="row" style="gap:.25rem">
                        <form method="post" action="{{ route('teacher.questions.move', $question->id) }}">@csrf<input type="hidden" name="dir" value="up"><button class="btn btn-ghost btn-sm btn-icon" @disabled($loop->first) title="Move up"><i class="ri-arrow-up-line"></i></button></form>
                        <form method="post" action="{{ route('teacher.questions.move', $question->id) }}">@csrf<input type="hidden" name="dir" value="down"><button class="btn btn-ghost btn-sm btn-icon" @disabled($loop->last) title="Move down"><i class="ri-arrow-down-line"></i></button></form>
                        <form method="post" action="{{ route('teacher.questions.destroy', $question->id) }}" data-confirm="Delete this question?">@csrf<button class="btn btn-ghost btn-sm btn-icon" title="Delete"><i class="ri-delete-bin-line"></i></button></form>
                    </div>
                </div>
                <div class="bold" style="white-space:pre-wrap">{{ $question->question_text }}</div>
                @if ($question->type === 'short')
                    <div class="small mt-1">@if ($question->model_answer)<span class="muted">Model answer:</span> <b style="color:var(--success)">{{ $question->model_answer }}</b>@else<span class="pill pill-warn"><i class="ri-quill-pen-line"></i> Graded by hand</span>@endif</div>
                @else
                    <div class="q-opts">
                        @foreach ($question->options as $option)<div class="{{ $option->is_correct ? 'ok' : '' }}"><i class="{{ $option->is_correct ? 'ri-checkbox-circle-fill' : 'ri-checkbox-blank-circle-line muted' }}"></i> {{ $option->option_text }}</div>@endforeach
                    </div>
                @endif
                @if ($question->explanation)<div class="small muted mt-1"><i class="ri-lightbulb-line"></i> {{ $question->explanation }}</div>@endif
                <details class="q-edit mt-2">
                    <summary class="btn btn-ghost btn-sm"><i class="ri-edit-line"></i> Edit</summary>
                    <div class="mt-2">@include('teacher.quizzes.question-form', ['question' => $question, 'action' => route('teacher.questions.update', $question->id)])</div>
                </details>
            </div>
        @endforeach
    </div>

    <div class="stack" style="position:sticky;top:calc(var(--topbar-h) + 1rem)">
        <a class="card ai-entry" href="{{ route('teacher.quizzes.ai', $quiz->id) }}">
            <i class="ri-quill-pen-line"></i>
            <span class="grow"><b>Make questions with AI</b><span class="small muted">From your PowerPoint slides or a topic. You choose which ones to keep.</span></span>
            <i class="ri-arrow-right-line"></i>
        </a>
        <div class="card" id="add">
            <div class="card-head"><h3><i class="ri-add-circle-line"></i> Add a question</h3></div>
            @include('teacher.quizzes.question-form', ['question' => null, 'action' => route('teacher.quizzes.questions.store', $quiz->id)])
        </div>
        <details class="card">
            <summary class="row-between" style="cursor:pointer;list-style:none"><h3 class="mb-0"><i class="ri-upload-cloud-2-line" style="color:var(--primary)"></i> Bulk import</h3><i class="ri-arrow-down-s-line"></i></summary>
            <form method="post" action="{{ route('teacher.quizzes.import', $quiz->id) }}" class="mt-2">
                @csrf
                <p class="small muted">Paste questions separated by a blank line. Put <b>*</b> before the correct option(s). Use <b>= answer</b> for short answer and <b>Answer: True</b> for true/false.</p>
                <div class="field"><textarea name="text" rows="9" style="font-family:ui-monospace,Consolas,monospace;font-size:.85rem" placeholder="1. What is the SI unit of force?
a) Joule
*b) Newton
c) Watt

2. Light travels faster than sound.
Answer: True

3. The powerhouse of the cell?
= mitochondria|mitochondrion"></textarea></div>
                <div class="row"><div class="field mb-0" style="width:120px"><label>Points each</label><input type="number" name="points" value="1" min="0.25" step="0.25"></div>
                <button class="btn btn-primary" style="align-self:flex-end"><i class="ri-upload-2-line"></i> Import</button></div>
            </form>
        </details>
    </div>
</div>
<style>@media (max-width: 960px) { #qLayout { grid-template-columns: minmax(0, 1fr) !important; } #qLayout > .stack:last-child { position: static !important; order: -1; } }</style>
@endsection
