{{-- A cancelled attempt as staff see it. $area is "teacher" or "admin". --}}
<div class="card mb-3 cancel-box">
    <h3 class="mb-1"><i class="ri-forbid-line"></i> This exam was cancelled</h3>
    <p class="mb-1"><b>Reason:</b> {{ \App\Models\Attempt::reasonText($attempt->cancel_reason) }}</p>
    <p class="small muted">Cancelled {{ H::date($attempt->cancelled_at) }}.</p>
    @if ($attempt->retake_until)
        <p class="mb-0"><span class="pill pill-good"><i class="ri-restart-line"></i> New exam allowed</span> <span class="small muted">The student can start it until {{ H::date($attempt->retake_until) }}.</span></p>
    @else
        @if ($attempt->retake_requested_at)
            <div class="alert alert-warn"><i class="ri-hand"></i><span>{{ $attempt->student->name }} asked for a new chance {{ H::ago($attempt->retake_requested_at) }}.</span></div>
        @endif
        <div class="row wrap">
            @if ($attempt->canBeGrantedRetake())
                <form method="post" action="{{ route($area.'.attempts.retake', $attempt->id) }}" data-confirm="Let {{ $attempt->student->name }} take this exam again from the beginning? They get the full time; the answers of this attempt are not carried over.">@csrf<button class="btn btn-primary" type="submit"><i class="ri-restart-line"></i> Allow a new exam</button></form>
            @endif
            <form method="post" action="{{ route($area.'.attempts.restore', $attempt->id) }}" data-confirm="Remove the cancellation and grade the saved answers?">@csrf<button class="btn btn-ghost" type="submit"><i class="ri-arrow-go-back-line"></i> Remove cancellation</button></form>
        </div>
        <p class="small muted mb-0 mt-1">"Remove cancellation" submits and grades the answers saved before the cancellation.{{ $attempt->canBeGrantedRetake() ? ' "Allow a new exam" starts over with a fresh attempt.' : '' }}</p>
    @endif
</div>
