{{-- Paginación del sistema (en español). El conteo lo muestra cada tabla en su pie. --}}
@if ($paginator->hasPages())
    <nav class="ei-pagination" role="navigation" aria-label="Paginación">
        @if ($paginator->onFirstPage())
            <span class="ei-page-link is-disabled" aria-disabled="true" aria-label="Anterior"><i class="bi bi-chevron-left"></i></span>
        @else
            <a class="ei-page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Anterior"><i class="bi bi-chevron-left"></i></a>
        @endif

        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="ei-page-link is-gap" aria-hidden="true">…</span>
            @endif

            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span class="ei-page-link is-active" aria-current="page">{{ $page }}</span>
                    @else
                        <a class="ei-page-link" href="{{ $url }}" aria-label="Ir a la página {{ $page }}">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach

        @if ($paginator->hasMorePages())
            <a class="ei-page-link" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Siguiente"><i class="bi bi-chevron-right"></i></a>
        @else
            <span class="ei-page-link is-disabled" aria-disabled="true" aria-label="Siguiente"><i class="bi bi-chevron-right"></i></span>
        @endif
    </nav>
@endif
