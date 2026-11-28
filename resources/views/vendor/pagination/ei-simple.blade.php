{{-- Paginación simple (anterior / siguiente) en español. --}}
@if ($paginator->hasPages())
    <nav class="ei-pagination" role="navigation" aria-label="Paginación">
        @if ($paginator->onFirstPage())
            <span class="ei-page-link is-disabled is-wide" aria-disabled="true"><i class="bi bi-chevron-left"></i> Anterior</span>
        @else
            <a class="ei-page-link is-wide" href="{{ $paginator->previousPageUrl() }}" rel="prev"><i class="bi bi-chevron-left"></i> Anterior</a>
        @endif

        @if ($paginator->hasMorePages())
            <a class="ei-page-link is-wide" href="{{ $paginator->nextPageUrl() }}" rel="next">Siguiente <i class="bi bi-chevron-right"></i></a>
        @else
            <span class="ei-page-link is-disabled is-wide" aria-disabled="true">Siguiente <i class="bi bi-chevron-right"></i></span>
        @endif
    </nav>
@endif
