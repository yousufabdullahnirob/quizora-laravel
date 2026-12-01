@php
    $type = $question?->type ?? 'mcq';
    $options = in_array($question?->type, ['mcq', 'multi'], true)
        ? $question->options->map(fn ($o) => ['text' => $o->option_text, 'correct' => $o->is_correct])->all()
        : array_fill(0, 4, ['text' => '', 'correct' => false]);
    $tfFalse = $question?->type === 'truefalse' && $question->options->firstWhere('is_correct', true)?->option_text === 'False';
    $uid = $question ? 'e'.$question->id : 'new';
@endphp
<form method="post" action="{{ $action }}" class="q-builder" data-qbuilder>
    @csrf
    <div class="field">
        <label>Question type</label>
        <div class="segmented" style="grid-auto-flow:row;grid-template-columns:repeat(2,minmax(0,1fr))">
            @foreach (\App\Models\Question::TYPES as $key => $label)
                <input type="radio" name="type" id="t-{{ $uid }}-{{ $key }}" value="{{ $key }}" @checked($type === $key)>
                <label for="t-{{ $uid }}-{{ $key }}">{{ $label }}</label>
            @endforeach
        </div>
    </div>
    <div class="field"><label>Question</label><textarea name="question_text" rows="3" placeholder="Type the question…" required>{{ $question?->question_text }}</textarea></div>

    <div class="field" data-section="choices">
        <label>Options <span class="muted">— tick the correct <span data-multi-word>answer</span></span></label>
        <div data-options>
            @foreach ($options as $i => $option)
                <div class="opt-row">
                    <label class="mark" title="Correct answer"><input type="{{ $type === 'multi' ? 'checkbox' : 'radio' }}" name="correct[]" value="{{ $i }}" @checked($option['correct'])></label>
                    <input type="text" name="options[]" value="{{ $option['text'] }}" placeholder="Option {{ chr(65 + $i) }}" maxlength="500">
                    <button type="button" class="btn btn-ghost btn-icon" data-remove-option title="Remove"><i class="ri-close-line"></i></button>
                </div>
            @endforeach
        </div>
        <button type="button" class="btn btn-ghost btn-sm" data-add-option><i class="ri-add-line"></i> Add option</button>
    </div>

    <div class="field" data-section="truefalse">
        <label>Correct answer</label>
        <div class="segmented">
            <input type="radio" name="tf_answer" id="tf-{{ $uid }}-t" value="true" @checked(! $tfFalse)><label for="tf-{{ $uid }}-t"><i class="ri-checkbox-circle-line"></i> True</label>
            <input type="radio" name="tf_answer" id="tf-{{ $uid }}-f" value="false" @checked($tfFalse)><label for="tf-{{ $uid }}-f"><i class="ri-close-circle-line"></i> False</label>
        </div>
    </div>

    <div class="field" data-section="short">
        <label>Model answer <span class="muted">(optional)</span></label>
        <input type="text" name="model_answer" value="{{ $question?->model_answer }}" placeholder="e.g. photosynthesis|photo-synthesis">
        <span class="hint">Auto-graded if it matches (ignores capital letters and extra spaces). Separate accepted answers with <b>|</b>. Leave empty to grade by hand.</span>
    </div>

    <div class="grid grid-2" style="gap:0 1rem">
        <div class="field"><label>Points</label><input type="number" name="points" min="0.25" max="100" step="0.25" value="{{ $question ? H::score($question->points) : 1 }}"></div>
        <div class="field"><label>Explanation <span class="muted">(shown in review)</span></label><input type="text" name="explanation" value="{{ $question?->explanation }}" placeholder="Why is this the answer?"></div>
    </div>
    <button class="btn btn-primary" type="submit"><i class="ri-{{ $question ? 'save-line' : 'add-line' }}"></i> {{ $question ? 'Save question' : 'Add question' }}</button>
</form>
