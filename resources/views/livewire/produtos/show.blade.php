<div class="product-workspace">
    <header class="product-heading">
<div>
<div class="product-eyebrow">Catálogo comercial / Detalhes</div>
<h1>Detalhes do artigo</h1>
<p class="product-muted">Identificação, preços e ligação à facturação num único lugar.</p>
</div>
<div class="product-actions">
<a class="product-btn" href="{{ route('produtos.index') }}">
<i class="fas fa-arrow-left" aria-hidden="true">
</i> Catálogo</a>@can('update', $produto)@if($produto->status)<a class="product-btn primary" href="{{ route('produtos.edit', $produto) }}">
<i class="fas fa-pen" aria-hidden="true">
</i> Editar artigo</a>@endif @endcan</div>
</header>
    @if($notice || session('status'))<div class="product-notice" role="status">{{ $notice ?? session('status') }}</div>@endif
    @if($failure)<div class="product-notice error" role="alert">{{ $failure }}</div>@endif
    <section class="product-panel">
<div class="product-detail-hero">
<span class="product-avatar {{ $produto->ProductType === 'S' ? 'service' : '' }}">@if($produto->imagem_path)<img src="{{ asset('storage/'.$produto->imagem_path) }}" alt="{{ $produto->ProductDescription }}">@else<i class="fas {{ $produto->ProductType === 'S' ? 'fa-briefcase' : 'fa-cube' }}" aria-hidden="true">
</i>@endif</span>
<div>
<div class="product-code">{{ $produto->ProductCode }}</div>
<h2>{{ $produto->ProductDescription }}</h2>
<div class="product-actions">
<span class="product-badge {{ $produto->status ? 'active' : 'inactive' }}">
<span class="product-dot">
</span>{{ $produto->status ? 'Activo' : 'Inactivo' }}</span>
<span class="product-badge blue">{{ $produto->tipo?->name ?? ($produto->ProductType === 'S' ? 'Serviço' : 'Produto') }}</span>
</div>
</div>
</div>
</section>
    <div class="product-detail-grid">
<div>
        <section class="product-panel">
<div class="product-panel-head">
<h2>Informação do artigo</h2>
<i class="fas fa-sliders-h product-muted" aria-hidden="true">
</i>
</div>
<div class="product-panel-body">
<dl class="product-definition">@foreach(['Código interno' => $produto->ProductCode, 'Categoria' => $produto->grupo?->descricao ?? 'Sem categoria', 'Código de barras / referência' => $produto->ProductNumberCode ?: 'Não definido', 'Unidade de medida' => $produto->price?->unidade ?? 'Não definida', 'Criado em' => $produto->created_at?->format('d/m/Y H:i') ?? '—', 'Última actualização' => $produto->updated_at?->format('d/m/Y H:i') ?? '—'] as $label => $value)<div>
<dt>{{ $label }}</dt>
<dd>{{ $value }}</dd>
</div>@endforeach</dl>
</div>
</section>
        <section class="product-panel">
<div class="product-panel-head">
<div>
<h2>Histórico de preços</h2>
<p class="product-muted">As últimas 20 alterações, da mais recente para a mais antiga.</p>
</div>
<span class="product-badge">{{ $history->count() }} registos</span>
</div>@if($history->count())<div class="product-table-scroll">
<table class="product-table" style="min-width:580px">
<caption class="sr-only">Histórico de preços do artigo</caption>
<thead>
<tr>
<th scope="col">Data</th>
<th scope="col">Preço anterior</th>
<th scope="col">Novo preço</th>
<th scope="col">Motivo</th>
</tr>
</thead>
<tbody>@foreach($history as $entry)<tr wire:key="price-history-{{ $entry->id }}">
<td class="product-muted">{{ $entry->created_at?->format('d/m/Y H:i') }}</td>
<td>{{ number_format($entry->old_price, 2, ',', '.') }} <span class="product-unit">Kz</span>
</td>
<td class="product-money">{{ number_format($entry->new_price, 2, ',', '.') }} <span class="product-unit">Kz</span>
</td>
<td>{{ $entry->motivo === 'created' ? 'Preço inicial' : ($entry->motivo ?: 'Alteração de preço') }}</td>
</tr>@endforeach</tbody>
</table>
</div>@else<div class="product-panel-body">
<p class="product-muted">Ainda não existem alterações de preço registadas para este artigo.</p>
</div>@endif</section>
    </div>
<aside>
        <section class="product-panel">
<div class="product-panel-head">
<h2>Preço actual</h2>
<span class="product-badge">{{ $produto->price?->unidade ?? 'UN' }}</span>
</div>
<div class="product-panel-body">@if($produto->price)<p class="product-muted">Preço de venda · IVA incluído</p>
<div class="product-price-total">{{ number_format($produto->price->venda, 2, ',', '.') }} <span class="product-unit">Kz</span>
</div>
<div class="product-breakdown">
<span>Preço sem IVA</span>
<strong>{{ number_format($produto->price->venda_sem_iva, 2, ',', '.') }} Kz</strong>
</div>
<div class="product-breakdown">
<span>IVA {{ number_format($produto->price->imposto, 0) }}%</span>
<strong>{{ number_format($produto->price->taxAmount, 2, ',', '.') }} Kz</strong>
</div>
<div class="product-breakdown">
<span>Preço de custo</span>
<strong>{{ number_format($produto->price->custo, 2, ',', '.') }} Kz</strong>
</div>@if($produto->price->exemptionReason)<hr class="product-divider">
<p class="product-muted">{{ $produto->price->exemptionReason->code }} · {{ $produto->price->exemptionReason->name }}</p>@endif @can('update', $produto)<hr class="product-divider">
<button type="button" class="product-btn" style="width:100%" wire:click="openPriceForm">
<i class="fas fa-tag" aria-hidden="true">
</i> Actualizar preço</button>@endcan @else<p class="product-note">O preço deste artigo ainda não está configurado.</p>@endif</div>
</section>
        <section class="product-panel">
<div class="product-panel-head">
<div>
<div class="product-eyebrow" style="margin-bottom:5px">Integração</div>
<h2>Facturação Hongayetu</h2>
</div>
<i class="fas fa-link product-muted" aria-hidden="true">
</i>
</div>
<div class="product-panel-body">@forelse($produto->externalMappings as $mapping)<span class="product-badge {{ $mapping->last_error ? 'error' : 'active' }}">
<span class="product-dot">
</span>{{ $mapping->last_error ? 'Requer atenção' : 'Sincronizado' }}</span>
<p class="product-sync-id">ID externo #{{ $mapping->external_product_id }}</p>
<p class="product-muted">Última sincronização<br>{{ $mapping->synced_at?->format('d/m/Y \à\s H:i') ?? '—' }}</p>@empty<span class="product-badge">Ainda não sincronizado</span>
<p class="product-muted" style="margin-top:12px">Ligue este artigo ao catálogo de facturação da sua empresa.</p>@endforelse @can('update', $produto)@if(in_array($produto->ProductType, ['P', 'S'], true))<hr class="product-divider">
<button type="button" class="product-btn" style="width:100%" wire:click="synchronize" wire:loading.attr="disabled" wire:target="synchronize">
<span wire:loading.remove wire:target="synchronize">
<i class="fas fa-sync-alt" aria-hidden="true">
</i> Sincronizar artigo</span>
<span wire:loading wire:target="synchronize">A sincronizar…</span>
</button>@else<p class="product-note" style="margin-top:14px">A sincronização está disponível para produtos e serviços.</p>@endif @endcan</div>
</section>
    </aside>
</div>
    @if($showPriceForm)
        <div class="product-modal-backdrop" x-data x-on:keydown.escape.window="$wire.set('showPriceForm', false)" x-on:click.self="$wire.set('showPriceForm', false)">
            <section class="product-modal" role="dialog" aria-modal="true" aria-labelledby="price-dialog-title" x-trap.inert.noscroll="true">
<h2 id="price-dialog-title">Actualizar preço</h2>
<p class="product-muted">{{ $produto->ProductDescription }}<br>O novo valor será registado no histórico do artigo.</p>
<form wire:submit="savePrice">
<div class="product-field">
<label for="new-product-price">Novo preço de venda · Kz *</label>
<input id="new-product-price" class="product-input" type="number" inputmode="decimal" min="100" step="0.01" wire:model="newPrice" autofocus>@error('newPrice')<p class="product-error">{{ $message }}</p>@enderror</div>
<div class="product-field">
<label for="product-price-reason">Motivo da alteração *</label>
<textarea id="product-price-reason" class="product-input" rows="3" maxlength="500" wire:model="priceReason" placeholder="Ex.: Actualização do custo do serviço">
</textarea>@error('priceReason')<p class="product-error">{{ $message }}</p>@enderror</div>
<p class="product-note" style="margin-top:16px">O valor final respeita os limites de preço configurados para o artigo.</p>
<div class="product-actions">
<button type="button" class="product-btn" wire:click="$set('showPriceForm', false)">Cancelar</button>
<button type="submit" class="product-btn primary" wire:loading.attr="disabled">
<span wire:loading.remove wire:target="savePrice">Guardar preço</span>
<span wire:loading wire:target="savePrice">A guardar…</span>
</button>
</div>
</form>
</section>
        </div>
    @endif
</div>
