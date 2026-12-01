{{-- One question with what the student answered (staff view). --}}
@php($selected = $answer?->selectedIds() ?? [])
<div class="row-between mb-1"><span class="q-num">Question {{ $number }} · {{ \App\Models\Question::TYPES[$question->type] }}</span><span class="pill">{{ isset($showAwarded) && $answer?->points_awarded !== null ? H::score($answer->points_awarded).' / ' : '' }}{{ H::score($question->points) }} pts</span></div>
<div class="q-text" style="margin:.3rem 0 1rem;font-size:1.02rem">{{ $question->question_text }}</div>
@if ($question->type === 'short')
    <div class="label mb-1">Student's answer</div>
    <div class="answer-box">{{ $answer?->answer_text ?: '— no answer —' }}</div>
    @if ($question->model_answer)<div class="small mt-1"><span class="muted">Model answer:</span> <b style="color:var(--success)">{{ $question->model_answer }}</b></div>@endif
@else
    <div class="options">
        @foreach ($question->options as $option)
            @php($picked = in_array($option->id, $selected, true))
            <div @class(['option static', 'is-correct' => $option->is_correct, 'is-wrong' => $picked && ! $option->is_correct])>
                <span class="key">{{ chr(65 + $loop->index) }}</span><span class="grow">{{ $option->option_text }}</span>
                @if ($picked)<span class="pill {{ $option->is_correct ? 'pill-good' : 'pill-bad' }}">Picked</span>@endif
            </div>
        @endforeach
        @if (! $selected)<div class="small muted">— no answer —</div>@endif
    </div>
@endif
