{{-- Sent to the browser only after the student has entered the exam. Correct answers are never printed here. --}}
@foreach ($questions as $question)
    @php
        $answer = $saved->get($question->id);
        $selected = $answer?->selectedIds() ?? [];
    @endphp
    <section class="question" data-index="{{ $loop->index }}" data-qid="{{ $question->id }}" data-type="{{ $question->type }}" data-flagged="{{ $answer?->flagged ? 1 : 0 }}">
        <div class="row-between">
            <span class="q-num">Question {{ $loop->iteration }} of {{ $loop->count }} · {{ H::score($question->points) }} pt{{ $question->points == 1 ? '' : 's' }}{{ $question->type === 'multi' ? ' · select all that apply' : '' }}</span>
            <button type="button" class="btn btn-ghost btn-sm" data-flag><i class="ri-flag-line"></i> <span>Mark for review</span></button>
        </div>
        <div class="q-text">{{ $question->question_text }}</div>
        @if ($question->type === 'short')
            <textarea name="ans[q{{ $question->id }}]" rows="4" placeholder="Type your answer…" maxlength="5000" data-answer>{{ $answer?->answer_text }}</textarea>
        @else
            <div class="options">
                @foreach ($question->options as $option)
                    <label class="option">
                        <input type="{{ $question->type === 'multi' ? 'checkbox' : 'radio' }}" name="ans[q{{ $question->id }}]{{ $question->type === 'multi' ? '[]' : '' }}" value="{{ $option->id }}" @checked(in_array($option->id, $selected, true)) data-answer>
                        <span class="key">{{ $question->type === 'truefalse' ? ($loop->first ? 'T' : 'F') : chr(65 + $loop->index) }}</span>
                        <span class="grow">{{ $option->option_text }}</span>
                    </label>
                @endforeach
            </div>
            @if ($question->type !== 'multi')<button type="button" class="btn btn-ghost btn-sm mt-1" data-clear><i class="ri-eraser-line"></i> Clear answer</button>@endif
        @endif
    </section>
@endforeach
