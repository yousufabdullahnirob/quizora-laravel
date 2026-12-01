@extends('layouts.app', ['title' => 'AI helper · '.$quiz->title])

@section('content')
<div class="breadcrumb"><a href="{{ route('teacher.quizzes') }}">Quizzes</a><i class="ri-arrow-right-s-line"></i><a href="{{ route('teacher.quizzes.questions', $quiz->id) }}">{{ $quiz->title }}</a><i class="ri-arrow-right-s-line"></i><span>AI helper</span></div>

<div class="page-head">
    <div>
        <h1>AI helper</h1>
        <p>Give your slides or a topic. Nothing joins the quiz until you accept it.</p>
    </div>
    <a class="btn btn-ghost" href="{{ route('teacher.quizzes.questions', $quiz->id) }}"><i class="ri-arrow-left-line"></i> Back to the quiz ({{ $questionCount }} {{ Str::plural('question', $questionCount) }})</a>
</div>

@if ($isSample)<div class="alert alert-warn"><i class="ri-information-line"></i><span>No AI service is connected yet. You will get <b>sample questions</b> that only show how this page works. Do not use them in a real exam.</span></div>@endif
@if ($failure)<div class="alert alert-error"><i class="ri-error-warning-line"></i><span>{{ $failure }}</span></div>@endif

<div class="grid ai-layout">
    <div class="stack" id="suggestions">
        @if ($runningSince)
            <div class="card writing" data-wait-url="{{ route('teacher.quizzes.ai.status', $quiz->id) }}" data-started="{{ $runningSince }}">
                <div class="row"><i class="ri-quill-pen-line"></i><div><b>Writing questions…</b><div class="small muted">They will appear here on their own. You can keep reviewing meanwhile.</div></div></div>
                <div class="small muted mt-1 hidden" data-slow-hint>This is taking longer than usual. If nothing arrives in a few minutes, the background worker (<code>php artisan queue:work</code>) may not be running.</div>
            </div>
        @endif
        @forelse ($suggestions as $suggestion)
            <div class="card q-item suggestion" id="s{{ $suggestion->id }}">
                <div class="row wrap mb-1" style="gap:.4rem">
                    <span class="pill pill-primary">Suggestion {{ $loop->iteration }}</span>
                    <span class="pill">{{ \App\Models\Question::TYPES[$suggestion->type] }}</span>
                    <span class="pill"><i class="ri-star-line"></i> {{ H::score($suggestion->points) }} pt{{ $suggestion->points == 1 ? '' : 's' }}</span>
                    @if ($suggestion->is_sample)<span class="pill pill-draft">Sample</span>@endif
                </div>
                <div class="bold" style="white-space:pre-wrap">{{ $suggestion->question_text }}</div>
                @if ($suggestion->type === 'short')
                    <div class="small mt-1">@if ($suggestion->model_answer)<span class="muted">Model answer:</span> <b style="color:var(--success)">{{ $suggestion->model_answer }}</b>@else<span class="pill pill-warn"><i class="ri-quill-pen-line"></i> Graded by hand</span>@endif</div>
                @else
                    <div class="q-opts">
                        @foreach ($suggestion->options as $option)<div class="{{ $option['is_correct'] ? 'ok' : '' }}"><i class="{{ $option['is_correct'] ? 'ri-checkbox-circle-fill' : 'ri-checkbox-blank-circle-line muted' }}"></i> {{ $option['option_text'] }}</div>@endforeach
                    </div>
                @endif
                @if ($suggestion->explanation)<div class="small muted mt-1"><i class="ri-lightbulb-line"></i> {{ $suggestion->explanation }}</div>@endif
                <div class="small muted mt-1">From: {{ $suggestion->source }}</div>
                <div class="verdict">
                    <form method="post" action="{{ route('teacher.suggestions.accept', $suggestion->id) }}">@csrf<button class="btn btn-success"><i class="ri-check-line"></i> Add to quiz</button></form>
                    <form method="post" action="{{ route('teacher.suggestions.reject', $suggestion->id) }}">@csrf<button class="btn btn-danger"><i class="ri-close-line"></i> Discard</button></form>
                </div>
            </div>
        @empty
            @unless ($runningSince)
                <div class="card"><div class="empty"><div class="ei"><i class="ri-quill-pen-line"></i></div><h3>No suggestions waiting</h3><p>Upload a PowerPoint or type a topic, then check each question before it goes in.</p></div></div>
            @endunless
        @endforelse
    </div>

    <div class="card ai-ask">
        <div class="card-head"><h3><i class="ri-file-upload-line"></i> Ask for questions</h3></div>
        <form method="post" action="{{ route('teacher.quizzes.ai.generate', $quiz->id) }}" enctype="multipart/form-data">
            @csrf
            <div class="field">
                <label for="slides">PowerPoint slides</label>
                <input type="file" id="slides" name="slides" accept=".pptx" data-max-kb="{{ $maxUploadKb }}">
                <span class="hint">.pptx, up to {{ round($maxUploadKb / 1024, 1) }} MB. Only the text on the slides is read.</span>
            </div>
            <div class="field">
                <label for="topic">Topic or instructions <span class="muted">(needed without slides)</span></label>
                <textarea id="topic" name="topic" rows="4" maxlength="2000" placeholder="e.g. Newton's laws of motion, first-year level">{{ old('topic') }}</textarea>
            </div>
            <div class="grid grid-2" style="gap:.75rem">
                <div class="field"><label for="count">How many</label><input type="number" id="count" name="count" value="{{ old('count', 5) }}" min="1" max="{{ config('quizora.ai.max_questions') }}" required></div>
                <div class="field"><label for="points">Points each</label><input type="number" id="points" name="points" value="{{ old('points', 1) }}" min="0.25" max="100" step="0.25" required></div>
            </div>
            <fieldset class="field type-picks">
                <legend class="label">Question types</legend>
                @foreach (\App\Models\Question::TYPES as $key => $name)
                    <label><input type="checkbox" name="types[]" value="{{ $key }}" @checked(in_array($key, old('types', ['mcq']), true))> {{ $name }}</label>
                @endforeach
            </fieldset>
            <button class="btn btn-primary btn-block" @disabled($runningSince)><i class="ri-quill-pen-line"></i> Write questions</button>
        </form>
    </div>
</div>
@endsection
