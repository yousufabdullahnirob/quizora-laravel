{{-- "Ask" tab of the results page: questions about this quiz's results, answered from the same numbers shown above. --}}
@php($suggested = ['How many students took the exam?', 'How did the class do overall?', 'Who failed or has not submitted?', 'Which questions did most students get wrong?'])
<div class="stack" id="ask">
    @if ($analystIsSample)
        <div class="alert alert-warn"><i class="ri-information-line"></i><span>No AI service is connected yet, so questions are not read: every answer shows the <b>main numbers</b> only.</span></div>
    @else
        <div class="small muted no-print"><i class="ri-shield-user-line"></i> The AI service sees this quiz's scores with students as "Student 1", "Student 2"… Names, roll numbers and emails are never sent; names are filled back in here.</div>
    @endif

    @forelse ($chat as $entry)
        <div class="card qa">
            <div class="qa-q"><span class="qa-mark">Q.</span><div>{{ $entry['question'] }}</div></div>
            @if ($entry['answer'] !== null)
                <div class="qa-a"><span class="qa-mark">A.</span><div class="qa-text">{{ $entry['answer'] }}</div></div>
            @elseif ($entry['error'] !== null)
                <div class="alert alert-error mt-1"><i class="ri-error-warning-line"></i><span>{{ $entry['error'] }}</span></div>
            @elseif ($chatRunningSince)
                <div class="writing qa-a" data-wait-url="{{ route('teacher.quizzes.ask.status', $quiz->id) }}" data-started="{{ $chatRunningSince }}">
                    <div class="row"><i class="ri-quill-pen-line"></i><b>Looking at the results…</b></div>
                    <div class="small muted mt-1 hidden" data-slow-hint>This is taking longer than usual. If nothing arrives in a few minutes, the background worker (<code>php artisan queue:work</code>) may not be running.</div>
                </div>
            @endif
        </div>
    @empty
        <div class="card"><div class="empty"><div class="ei"><i class="ri-question-answer-line"></i></div><h3>Ask about these results</h3><p>Ask in your own words, in Bangla or English. The answer uses only this quiz's results.</p></div></div>
    @endforelse

    <div class="card no-print">
        <form method="post" action="{{ route('teacher.quizzes.ask', $quiz->id) }}">
            @csrf
            <div class="field">
                <label for="question">Your question</label>
                <textarea id="question" name="question" rows="2" maxlength="500" required placeholder="e.g. Koijon fail korse?">{{ old('question') }}</textarea>
                @error('question')<span class="hint" style="color:var(--danger)">{{ $message }}</span>@enderror
            </div>
            <div class="row-between wrap" style="gap:.75rem">
                <button class="btn btn-primary" @disabled($chatRunningSince)><i class="ri-send-plane-line"></i> Ask</button>
                @if ($chat !== [])
                    <button class="btn btn-ghost btn-sm" form="clearChat" @disabled($chatRunningSince)><i class="ri-delete-bin-line"></i> Clear conversation</button>
                @endif
            </div>
        </form>
        @if ($chat !== [])
            <form id="clearChat" method="post" action="{{ route('teacher.quizzes.ask.clear', $quiz->id) }}">@csrf</form>
        @endif
        <form method="post" action="{{ route('teacher.quizzes.ask', $quiz->id) }}" class="row wrap mt-2" style="gap:.4rem">
            @csrf
            <span class="small muted">Try:</span>
            @foreach ($suggested as $text)
                <button class="btn btn-ghost btn-sm" name="question" value="{{ $text }}" @disabled($chatRunningSince)>{{ $text }}</button>
            @endforeach
        </form>
    </div>
</div>
