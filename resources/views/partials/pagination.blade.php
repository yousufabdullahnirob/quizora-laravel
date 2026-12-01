@if ($paginator->hasPages())
    <div class="row-between mt-2" style="padding:0 1.25rem 1rem">
        <span class="small muted">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }} · {{ $paginator->total() }} total</span>
        <div class="row">
            @if ($paginator->onFirstPage())<span class="btn btn-ghost btn-sm" aria-disabled="true" style="opacity:.5">Previous</span>@else<a class="btn btn-ghost btn-sm" href="{{ $paginator->previousPageUrl() }}">Previous</a>@endif
            @if ($paginator->hasMorePages())<a class="btn btn-ghost btn-sm" href="{{ $paginator->nextPageUrl() }}">Next</a>@else<span class="btn btn-ghost btn-sm" aria-disabled="true" style="opacity:.5">Next</span>@endif
        </div>
    </div>
@endif
