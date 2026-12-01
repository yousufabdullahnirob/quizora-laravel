@php($isNew = ! $quiz->exists)
@extends('layouts.app', ['title' => $isNew ? 'New quiz' : 'Edit quiz'])

@section('content')
<div class="breadcrumb"><a href="{{ route('teacher.quizzes') }}">Quizzes</a><i class="ri-arrow-right-s-line"></i><span>{{ $isNew ? 'New quiz' : $quiz->title }}</span></div>
<div class="page-head"><div><h1>{{ $isNew ? 'Create a quiz' : 'Quiz settings' }}</h1><p>Set the timer, schedule and rules. You'll add questions next.</p></div></div>

<form method="post" action="{{ $isNew ? route('teacher.quizzes.store') : route('teacher.quizzes.update', $quiz->id) }}">
    @csrf
    <div class="grid grid-2" style="align-items:start">
        <div class="stack">
            <div class="card">
                <div class="card-head"><h3><i class="ri-file-text-line"></i> Basics</h3></div>
                <div class="field"><label>Class</label>
                    <select name="class_id" required>
                        @foreach ($classes as $class)<option value="{{ $class->id }}" @selected((int) old('class_id', $quiz->class_id) === $class->id)>{{ $class->name }}</option>@endforeach
                    </select>
                </div>
                <div class="field"><label>Title</label><input name="title" value="{{ old('title', $quiz->title) }}" placeholder="e.g. Chapter 3 — Motion" required maxlength="150"></div>
                <div class="field mb-0"><label>Instructions <span class="muted">(shown before starting)</span></label><textarea name="description" rows="4" placeholder="e.g. Answer all questions. Calculators allowed.">{{ old('description', $quiz->description) }}</textarea></div>
            </div>

            <div class="card">
                <div class="card-head"><h3><i class="ri-timer-flash-line"></i> Timer &amp; schedule</h3></div>
                <div class="field"><label>Time limit (minutes) <span class="muted">(every student gets exactly this much)</span></label>
                    <input type="number" name="time_limit_minutes" min="0" max="600" value="{{ old('time_limit_minutes', $quiz->time_limit_minutes) }}" placeholder="e.g. 30 — empty for no limit">
                    <div class="row wrap mt-1" style="gap:.35rem">
                        @foreach ([10, 15, 20, 30, 45, 60, 90] as $minutes)<button type="button" class="btn btn-ghost btn-sm" data-set-input="time_limit_minutes" data-value="{{ $minutes }}">{{ $minutes }}m</button>@endforeach
                    </div>
                </div>
                <div class="grid grid-2" style="gap:0 1rem">
                    <div class="field"><label>Opens at</label><input type="datetime-local" name="start_time" value="{{ old('start_time', H::inputDate($quiz->start_time)) }}"><span class="hint">Empty = opens as soon as you publish</span></div>
                    <div class="field"><label>Deadline</label><input type="datetime-local" name="end_time" value="{{ old('end_time', H::inputDate($quiz->end_time)) }}"><span class="hint">Empty = no deadline. With a time limit, this is the last time a student can start.</span></div>
                </div>
                <label class="switch"><span><span class="t">Allow late submissions</span><br><span class="d">Students can still take it after the deadline — marked as late.</span></span><input type="checkbox" name="allow_late" value="1" @checked($errors->any() ? old('allow_late') : $quiz->allow_late)></label>
                <p class="hint mb-0 mt-1"><i class="ri-notification-3-line"></i> Students get reminders 1 hour and 10 minutes before it opens, an alert when it goes live, and a warning 1 hour before the deadline.</p>
            </div>
        </div>

        <div class="stack">
            <div class="card">
                <div class="card-head"><h3><i class="ri-settings-4-line"></i> Rules</h3></div>
                <div class="grid grid-2" style="gap:0 1rem">
                    <div class="field"><label>Attempts allowed</label>
                        <select name="max_attempts">
                            @foreach (collect([1, 2, 3, 5, 10, 0])->push((int) $quiz->max_attempts)->unique() as $n)<option value="{{ $n }}" @selected((int) old('max_attempts', $quiz->max_attempts) === $n)>{{ $n === 0 ? 'Unlimited' : $n }}</option>@endforeach
                        </select>
                        <span class="hint">A cancelled exam blocks any further attempt.</span>
                    </div>
                    <div class="field"><label>Pass mark (%)</label><input type="number" name="pass_percent" min="0" max="100" value="{{ old('pass_percent', $quiz->pass_percent) }}"></div>
                </div>
                <div class="field"><label>Negative marking (wrong MCQ answers)</label>
                    <select name="negative_marking">
                        @foreach (['0' => 'None', '0.25' => "−25% of the question's points", '0.5' => "−50% of the question's points", '1' => "−100% of the question's points"] as $value => $label)
                            <option value="{{ $value }}" @selected((float) old('negative_marking', $quiz->negative_marking) === (float) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <label class="switch"><span><span class="t">Shuffle questions</span><br><span class="d">Each student gets a different order.</span></span><input type="checkbox" name="shuffle_questions" value="1" @checked($errors->any() ? old('shuffle_questions') : $quiz->shuffle_questions)></label>
                <label class="switch"><span><span class="t">Shuffle answer options</span><br><span class="d">Mixes up A/B/C/D for each student.</span></span><input type="checkbox" name="shuffle_options" value="1" @checked($errors->any() ? old('shuffle_options') : $quiz->shuffle_options)></label>
            </div>

            <div class="card">
                <div class="card-head"><h3><i class="ri-eye-line"></i> When can students see results?</h3></div>
                <div class="stack-sm">
                    @foreach (['immediately' => ['Right after submitting', 'Score and correct answers appear instantly.'], 'after_deadline' => ['After the deadline', 'Keeps answers secret until everyone has finished.'], 'manual' => ['When I release them', 'You press "Release results" on the results page.']] as $value => [$label, $help])
                        <label class="option" style="align-items:flex-start">
                            <input type="radio" name="show_results" value="{{ $value }}" @checked(old('show_results', $quiz->show_results) === $value)>
                            <span class="key"><i class="ri-check-line"></i></span>
                            <span><b>{{ $label }}</b><br><span class="small muted">{{ $help }}</span></span>
                        </label>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <div class="row mt-3" style="justify-content:flex-end">
        <a class="btn btn-ghost" href="{{ $isNew ? route('teacher.quizzes') : route('teacher.quizzes.questions', $quiz->id) }}">Cancel</a>
        <button class="btn btn-primary btn-lg" type="submit"><i class="ri-save-3-line"></i> {{ $isNew ? 'Create & add questions' : 'Save settings' }}</button>
    </div>
</form>
@endsection
