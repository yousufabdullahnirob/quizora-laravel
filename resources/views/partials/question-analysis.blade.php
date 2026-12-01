<div class="card">
    <p class="small muted">How many students answered each question correctly. Low scores may mean a tricky (or unclear) question.</p>
    @foreach ($analysis as $row)
        @php($question = $row['question'])
        <div class="bar-row">
            <span class="rank-num">Q{{ $loop->iteration }}</span>
            <div style="min-width:0">
                <div class="small bold truncate">{{ $question->question_text }}</div>
                @if ($row['correct_pct'] === null)
                    <div class="tiny muted">No answers yet{{ $question->type === 'short' && ! $question->model_answer ? ' · graded by hand' : '' }}</div>
                @else
                    <div class="progress mt-1 {{ H::tone($row['correct_pct']) }}"><span style="width:{{ $row['correct_pct'] }}%"></span></div>
                    @if ($question->type !== 'short')<div class="tiny muted mt-1">@foreach ($question->options as $option)<span style="margin-right:.8rem;{{ $option->is_correct ? 'color:var(--success);font-weight:700' : '' }}">{{ chr(65 + $loop->index) }}: {{ $row['picks'][$option->id] ?? 0 }}</span>@endforeach</div>@endif
                @endif
            </div>
            <b class="small" style="text-align:right">{{ $row['correct_pct'] === null ? '—' : $row['correct_pct'].'%' }}</b>
        </div>
    @endforeach
</div>
