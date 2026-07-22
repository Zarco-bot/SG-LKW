{{--
    Paginacion con el sistema visual de LKW (clase .pag de public/css/lkw.css).
    Sin Tailwind ni Bootstrap. Estados: anterior, siguiente, activo y
    deshabilitado. En pantallas pequenas se ocultan los numeros y se muestra
    "Pagina X de Y". Navegacion accesible (role, aria-label, aria-current).
--}}
@if ($paginator->hasPages())
    <nav class="pag" role="navigation" aria-label="Paginacion de resultados">

        {{-- Anterior --}}
        @if ($paginator->onFirstPage())
            <span class="deshabilitado" aria-disabled="true">&lsaquo; Anterior</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Pagina anterior">&lsaquo; Anterior</a>
        @endif

        {{-- Numeros de pagina (se ocultan en movil) --}}
        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="pag-n puntos" aria-hidden="true">{{ $element }}</span>
            @endif

            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span class="pag-n activo" aria-current="page" aria-label="Pagina {{ $page }}, actual">{{ $page }}</span>
                    @else
                        <a class="pag-n" href="{{ $url }}" aria-label="Ir a la pagina {{ $page }}">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach

        {{-- Resumen compacto (visible solo en movil) --}}
        <span class="pag-info" aria-hidden="true">Pagina {{ $paginator->currentPage() }} de {{ $paginator->lastPage() }}</span>

        {{-- Siguiente --}}
        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Pagina siguiente">Siguiente &rsaquo;</a>
        @else
            <span class="deshabilitado" aria-disabled="true">Siguiente &rsaquo;</span>
        @endif
    </nav>
@endif
