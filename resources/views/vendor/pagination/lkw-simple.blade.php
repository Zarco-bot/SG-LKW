{{--
    Paginacion SIMPLE (solo anterior/siguiente) con el sistema visual de LKW.
    Se usa con ->simplePaginate(). Sin Tailwind ni Bootstrap. Accesible.
--}}
@if ($paginator->hasPages())
    <nav class="pag" role="navigation" aria-label="Paginacion de resultados">

        {{-- Anterior --}}
        @if ($paginator->onFirstPage())
            <span class="deshabilitado" aria-disabled="true">&lsaquo; Anterior</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Pagina anterior">&lsaquo; Anterior</a>
        @endif

        {{-- Siguiente --}}
        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Pagina siguiente">Siguiente &rsaquo;</a>
        @else
            <span class="deshabilitado" aria-disabled="true">Siguiente &rsaquo;</span>
        @endif
    </nav>
@endif
