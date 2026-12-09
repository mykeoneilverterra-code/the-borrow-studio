@if($page->hasPages())
<nav class="tbs-cat-pages" aria-label="Pagination">
    @if($page->previousPageUrl())<a class="table-action" rel="prev" href="{{ $page->previousPageUrl() }}">← Previous</a>@else<span>Previous</span>@endif
    <span>Page {{ $page->currentPage() }} of {{ $page->lastPage() }}</span>
    @if($page->nextPageUrl())<a class="table-action" rel="next" href="{{ $page->nextPageUrl() }}">Next →</a>@else<span>Next</span>@endif
</nav>
@endif
