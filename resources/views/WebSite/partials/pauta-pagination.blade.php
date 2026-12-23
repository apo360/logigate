@php($pagination = $listing['meta'])
@if($listing['success'] && $pagination['total'] > 0)
    @if($pagination['current_page'] > 1)
        <a href="{{ route('consultar.pauta', array_merge($filters, ['page' => $pagination['current_page'] - 1])) }}">Anterior</a>
    @endif
    <span>Página {{ $pagination['current_page'] }} de {{ $pagination['last_page'] }}</span>
    @if($pagination['current_page'] < $pagination['last_page'])
        <a href="{{ route('consultar.pauta', array_merge($filters, ['page' => $pagination['current_page'] + 1])) }}">Seguinte</a>
    @endif
@endif
