@if($selection)
    <h2>{{ $selection['codigo'] }} · {{ $selection['descricao'] }}</h2>
    @include('WebSite.partials.pauta-detail')
    @if($directory && empty($directory['error']))
        @foreach($directory['profiles'] as $profile)
            <article><h3>{{ $profile->public_name }}</h3><p>{{ $profile->public_location }}</p></article>
        @endforeach
    @endif
    <a class="secondary full" href="{{ route('marketplace', array_merge(\Illuminate\Support\Arr::only($filters, ['months','location','recurrence']), ['pauta_id' => $selection['id'], 'codigo' => $selection['codigo'], 'mercadoria_descricao' => $selection['descricao'], 'pauta_q' => $filters['q'] ?? '', 'pauta_page' => $filters['page'] ?? 1, 'pauta_per_page' => $filters['per_page'] ?? 20])) }}">Ver todos no marketplace →</a>
@endif
