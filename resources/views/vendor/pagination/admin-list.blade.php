@if ($paginator->hasPages())
    <nav class="admin-pagination" aria-label="Pagination Navigation">
        <p class="admin-pagination-summary">
            Showing {{ $paginator->firstItem() }} to {{ $paginator->lastItem() }} of {{ $paginator->total() }} results
        </p>
        <ul class="admin-pagination-links">
            @if ($paginator->onFirstPage())
                <li><span class="is-disabled" aria-disabled="true">Previous</span></li>
            @else
                <li><a href="{{ $paginator->previousPageUrl() }}" rel="prev">Previous</a></li>
            @endif

            @php
                $start = max(1, $paginator->currentPage() - 2);
                $end = min($paginator->lastPage(), $paginator->currentPage() + 2);
            @endphp

            @if ($start > 1)
                <li><a href="{{ $paginator->url(1) }}" aria-label="Go to page 1">1</a></li>
                @if ($start > 2)
                    <li><span class="is-ellipsis" aria-hidden="true">&hellip;</span></li>
                @endif
            @endif

            @for ($page = $start; $page <= $end; $page++)
                @if ($page === $paginator->currentPage())
                    <li><span aria-current="page">{{ $page }}</span></li>
                @else
                    <li><a href="{{ $paginator->url($page) }}" aria-label="Go to page {{ $page }}">{{ $page }}</a></li>
                @endif
            @endfor

            @if ($end < $paginator->lastPage())
                @if ($end < $paginator->lastPage() - 1)
                    <li><span class="is-ellipsis" aria-hidden="true">&hellip;</span></li>
                @endif
                <li>
                    <a href="{{ $paginator->url($paginator->lastPage()) }}" aria-label="Go to page {{ $paginator->lastPage() }}">
                        {{ $paginator->lastPage() }}
                    </a>
                </li>
            @endif

            @if ($paginator->hasMorePages())
                <li><a href="{{ $paginator->nextPageUrl() }}" rel="next">Next</a></li>
            @else
                <li><span class="is-disabled" aria-disabled="true">Next</span></li>
            @endif
        </ul>
    </nav>
@endif
