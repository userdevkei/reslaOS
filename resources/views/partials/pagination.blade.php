@if ($paginator->hasPages() || $paginator->total() > 0)
<nav class="pagination" role="navigation" aria-label="Pagination">
    <div class="pagination-info">
        @if ($paginator->total() > 0)
            Showing {{ number_format($paginator->firstItem()) }}–{{ number_format($paginator->lastItem()) }} of {{ number_format($paginator->total()) }}
        @endif
    </div>

    @if ($paginator->hasPages())
        <ul class="pagination-list">
            @if ($paginator->onFirstPage())
                <li><span class="page disabled" aria-disabled="true" aria-label="Previous">‹</span></li>
            @else
                <li><a class="page" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Previous">‹</a></li>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <li><span class="page dots">{{ $element }}</span></li>
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <li><span class="page active" aria-current="page">{{ $page }}</span></li>
                        @else
                            <li><a class="page" href="{{ $url }}">{{ $page }}</a></li>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <li><a class="page" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Next">›</a></li>
            @else
                <li><span class="page disabled" aria-disabled="true" aria-label="Next">›</span></li>
            @endif
        </ul>
    @endif
</nav>
@endif
