@forelse($documentos as $documento)
    <div class="document-row"><span class="document-symbol">@include('WebSite.ClienteAppPage.partials.icon', ['icon' => 'file'])</span><div class="document-info"><strong>{{ $documento->nome_original }}</strong><small>{{ strtoupper($documento->extension ?: 'Ficheiro') }} · {{ $documento->created_at?->format('d/m/Y') ?? 'Sem data' }} · {{ $documento->contexto === 'processo' ? 'Documento de processo' : 'Documento do cliente' }}</small>
        @if(($showProcessLink ?? false) && $documento->contexto === 'processo')<a href="{{ route('cliente.portal.processos.show', $documento->processo_id) }}">Ver processo associado</a>@endif
    </div>
        @if($documento->storage_key)<a class="button button-small" href="{{ route('cliente.portal.documentos.download', $documento->id) }}" aria-label="Descarregar {{ $documento->nome_original }}">@include('WebSite.ClienteAppPage.partials.icon', ['icon' => 'download'])<span>Descarregar</span></a>@else<span class="text-muted">Indisponível</span>@endif
    </div>
@empty
    <div class="empty-state">@include('WebSite.ClienteAppPage.partials.icon', ['icon' => 'file'])<h3>Nenhum documento partilhado</h3><p>Os documentos disponibilizados pela sua empresa aparecerão aqui.</p></div>
@endforelse
