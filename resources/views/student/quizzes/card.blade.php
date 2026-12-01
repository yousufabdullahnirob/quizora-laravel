<div class="card quiz-card c-{{ $quiz->schoolClass->color }}">
    <div class="row-between"><span class="pill"><i class="ri-team-line"></i> {{ $quiz->schoolClass->name }}</span><x-state-pill :state="$quiz->view_state" /></div>
    <a class="qc-title" href="{{ route('student.quizzes.show', $quiz->id) }}">{{ $quiz->title }}</a>
    <div class="qc-meta">
        <span><i class="ri-question-line"></i> {{ $quiz->questions_count }} Qs · {{ H::score($quiz->total_points ?? 0) }} pts</span>
        <span><i class="ri-timer-line"></i> {{ $quiz->time_limit_minutes ? $quiz->time_limit_minutes.' min' : 'No limit' }}</span>
        <span><i class="ri-repeat-line"></i> {{ $quiz->max_attempts === 0 ? 'Unlimited' : $quiz->my_attempts.'/'.$quiz->max_attempts.' tries' }}</span>
    </div>
    @if ($quiz->view_state['key'] === 'upcoming' && $quiz->start_time)
        <div class="small"><i class="ri-calendar-event-line"></i> Opens <b>{{ H::date($quiz->start_time) }}</b> · <span class="muted" data-countdown-text="{{ H::iso($quiz->start_time) }}"></span></div>
    @elseif ($quiz->view_state['key'] === 'live' && $quiz->end_time)
        <div class="small"><i class="ri-flag-2-line"></i> {{ $quiz->time_limit_minutes ? 'Start by' : 'Due' }} <b>{{ H::date($quiz->end_time) }}</b> · <span style="color:var(--warning);font-weight:700" data-countdown-text="{{ H::iso($quiz->end_time) }}"></span></div>
    @endif
    <div class="qc-foot">
        <span class="small muted">by {{ $quiz->schoolClass->teacher->name }}</span>
        @if ($quiz->in_progress_id)
            <a class="btn btn-primary btn-sm" href="{{ route('student.attempts.take', $quiz->in_progress_id) }}"><i class="ri-play-circle-line"></i> Resume</a>
        @elseif ($quiz->can_start)
            <a class="btn btn-primary btn-sm" href="{{ route('student.quizzes.show', $quiz->id) }}"><i class="ri-play-circle-line"></i> {{ $quiz->my_submitted ? 'Retake' : 'Start' }}</a>
        @else
            <a class="btn btn-ghost btn-sm" href="{{ route('student.quizzes.show', $quiz->id) }}">Details <i class="ri-arrow-right-line"></i></a>
        @endif
    </div>
</div>
