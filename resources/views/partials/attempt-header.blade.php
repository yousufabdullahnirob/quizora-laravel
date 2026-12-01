@php($cancelled = $attempt->status === 'cancelled')
<div class="card mb-3">
    <div class="row wrap" style="gap:1.5rem">
        @php($showScore = $attempt->status === 'submitted' && ! $attempt->needs_grading)
        <div class="ring-score {{ $showScore ? H::tone($attempt->percent()) : '' }}" style="--p:{{ $showScore ? $attempt->percent() : 0 }}"><div><div class="v">{{ $showScore ? $attempt->percent().'%' : ($cancelled ? '—' : '…') }}</div><div class="l">{{ $cancelled ? 'cancelled' : H::score($attempt->score).'/'.H::score($attempt->max_score) }}</div></div></div>
        <div class="grow">
            <div class="row mb-1"><x-avatar :user="$attempt->student" /><span><b style="font-size:1.15rem;display:block">{{ $attempt->student->name }}</b><span class="small muted">{{ $attempt->student->email }}{{ $attempt->student->roll_no ? ' · Roll '.$attempt->student->roll_no : '' }}</span></span></div>
            <div class="row wrap mt-1" style="gap:.4rem">
                @if ($attempt->status === 'in_progress')<span class="pill pill-info">In progress</span>@endif
                @if ($attempt->needs_grading)<span class="pill pill-warn"><i class="ri-quill-pen-line"></i> Needs grading</span>@elseif ($attempt->status === 'submitted')<span class="pill pill-good"><i class="ri-check-line"></i> Graded</span>@endif
                @if ($attempt->is_late)<span class="pill pill-late">Late</span>@endif
                @if ($attempt->auto_submitted)<span class="pill"><i class="ri-timer-line"></i> Auto-submitted</span>@endif
                @if ($cancelled)<span class="pill pill-danger"><i class="ri-forbid-line"></i> Cancelled</span>@endif
                <span class="pill"><i class="ri-calendar-line"></i> {{ H::date($attempt->submitted_at ?? $attempt->started_at) }}</span>
                @if ($attempt->submitted_at)<span class="pill"><i class="ri-hourglass-line"></i> {{ H::duration($attempt->started_at->diffInSeconds($attempt->submitted_at)) }}</span>@endif
            </div>
        </div>
    </div>
</div>
