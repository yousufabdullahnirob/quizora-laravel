{{-- Everyone whose exam was cancelled by a connection problem. $area is "teacher" or "admin". --}}
@if ($awaiting->isNotEmpty())
    <div class="card mb-3 no-print" id="retakeAll">
        <div class="row-between" style="gap:1rem;flex-wrap:wrap">
            <div class="grow" style="min-width:240px">
                <h3 class="mb-1"><i class="ri-wifi-off-line"></i> {{ $awaiting->count() }} {{ Str::plural('exam', $awaiting->count()) }} cancelled by a lost internet connection</h3>
                <p class="small muted mb-0">{{ $awaiting->map(fn ($a) => $a->student->name.($a->retake_requested_at ? ' (asked)' : ''))->implode(', ') }}</p>
            </div>
            @if ($quiz->status === 'published')
                <form method="post" action="{{ route($area.'.quizzes.retake-all', $quiz->id) }}" data-confirm="Allow a new exam for all {{ $awaiting->count() }} of these students? Each starts from the beginning with the full time; earlier answers are not carried over.">
                    @csrf<button class="btn btn-primary" type="submit"><i class="ri-restart-line"></i> Allow a new exam for all {{ $awaiting->count() }}</button>
                </form>
            @else
                <span class="pill pill-warn"><i class="ri-lock-line"></i> Reopen the quiz to allow new exams</span>
            @endif
        </div>
    </div>
@endif
