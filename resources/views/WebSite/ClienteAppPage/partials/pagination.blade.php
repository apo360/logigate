@if($paginator->total() > 0)
<nav class="portal-pagination" aria-label="Paginação de {{ $label ?? 'resultados' }}">
    <span>{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} de {{ $paginator->total() }} <span class="pagination-page">· Página {{ $paginator->currentPage() }} de {{ $paginator->lastPage() }}</span></span>
    <div>@if($paginator->onFirstPage())<span class="button button-small button-disabled" aria-disabled="true">Anterior</span>@else<a class="button button-small" href="{{ $paginator->previousPageUrl() }}" rel="prev">Anterior</a>@endif
        @if($paginator->hasMorePages())<a class="button button-small" href="{{ $paginator->nextPageUrl() }}" rel="next">Seguinte</a>@else<span class="button button-small button-disabled" aria-disabled="true">Seguinte</span>@endif</div>
</nav>
@endif
