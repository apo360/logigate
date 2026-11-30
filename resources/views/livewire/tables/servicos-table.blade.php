<div class="product-workspace">
    <header class="product-heading">
        <div>
            <div class="product-eyebrow">Catálogo comercial</div>
            <h1>Serviços e produtos</h1>
            <p class="product-muted">Organize os seus artigos, acompanhe preços e mantenha o catálogo actualizado.</p>
        </div>
        @can('create', \App\Models\Produto::class)
            <a href="{{ route('produtos.create') }}" class="product-btn primary">
                <i class="fas fa-plus" aria-hidden="true"></i> 
                Novo artigo
            </a>
        @endcan
    </header>
    @if(session('productNotice'))<div class="product-notice" role="status">{{ session('productNotice') }}</div>@endif
    <div class="product-stats" aria-label="Resumo do catálogo">
        @foreach([['Artigos no catálogo', $summary->total, 'fa-layer-group'], ['Artigos activos', $summary->active, 'fa-check'], ['Serviços', $summary->services, 'fa-briefcase'], ['Produtos', $summary->products, 'fa-cube']] as [$label, $value, $icon])
            <div class="product-stat">
            <div>
            <span class="product-muted">{{ $label }}</span>
            <strong>{{ number_format($value ?? 0, 0, ',', '.') }}</strong>
            </div>
            <span class="product-stat-icon">
            <i class="fas {{ $icon }}" aria-hidden="true">
            </i>
            </span>
            </div>
        @endforeach
    </div>
    <section class="product-panel" aria-label="Pesquisar catálogo">
        <div class="product-panel-head">
            <div class="product-tabs" aria-label="Estado dos artigos">
                @foreach(['' => 'Todos os artigos', '1' => 'Activos', '0' => 'Inactivos'] as $value => $label)
                    <button type="button" class="product-tab {{ (string) $status === (string) $value ? 'active' : '' }}" wire:click="$set('status', '{{ $value }}')" aria-pressed="{{ (string) $status === (string) $value ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </div>
            <span class="product-badge">{{ $products->total() }} resultados</span>
        </div>
        <div class="product-filters">
            <div class="product-field">
                <label for="product-search">Pesquisar artigo</label>
                    <div class="product-search">
                        <i class="fas fa-search" aria-hidden="true">
                        </i>
                        <input id="product-search" class="product-input" type="search" wire:model.live.debounce.350ms="search" placeholder="Nome, código ou código de barras" autocomplete="off">
                    </div>
                </div>
            <div class="product-field">
            <label for="product-type">Tipo de artigo</label>
            <select id="product-type" class="product-input" wire:model.live="productType">
            <option value="">Todos os tipos</option>@foreach($productTypes as $type)<option value="{{ $type->code }}">{{ $type->name }}</option>@endforeach</select>
            </div>
                        <div class="product-field">
            <label for="product-category">Categoria</label>
            <select id="product-category" class="product-input" wire:model.live="category">
            <option value="">Todas as categorias</option>@foreach($categories as $item)<option value="{{ $item->id }}">{{ $item->descricao }}</option>@endforeach</select>
            </div>
                        <div class="product-field">
            <label for="product-tax">Imposto</label>
            <select id="product-tax" class="product-input" wire:model.live="taxa">
            <option value="">Todas as taxas</option>@foreach($taxas->unique('TaxPercentage') as $tax)<option value="{{ $tax->TaxPercentage }}">{{ $tax->Description }} · {{ number_format($tax->TaxPercentage, 0) }}%</option>@endforeach</select>
            </div>
        </div>
        <div class="product-filter-foot">
<div>O catálogo apresentado pertence à empresa activa. @if($hasFilters)<button type="button" class="product-link" wire:click="clearFilters">Limpar filtros</button>@endif</div>
<div>
<label for="product-per-page">Por página</label> <select id="product-per-page" wire:model.live="perPage" aria-label="Artigos por página" class="product-input" style="width:auto;min-height:30px;padding:4px 8px">@foreach([10,15,25,50] as $size)<option value="{{ $size }}">{{ $size }}</option>@endforeach</select>
</div>
</div>
        <div wire:loading.delay role="status" class="product-loading">
<i class="fas fa-circle-notch fa-spin" aria-hidden="true">
</i> A actualizar o catálogo…</div>
        @if($products->count())
            <div class="product-table-scroll" wire:loading.class="opacity-50">
                <table class="product-table">
<caption class="sr-only">Catálogo de serviços e produtos da empresa activa</caption>
<thead>
<tr>
                    <th scope="col" aria-sort="{{ $sortField === 'ProductDescription' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : 'none' }}">
<button type="button" wire:click="sortBy('ProductDescription')">Artigo <i class="fas fa-sort" aria-hidden="true">
</i>
</button>
</th>
                    <th scope="col">Categoria</th>
<th scope="col">Preço sem IVA</th>
<th scope="col" aria-sort="{{ $sortField === 'price.venda' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : 'none' }}">
<button type="button" wire:click="sortBy('price.venda')">Preço de venda <i class="fas fa-sort" aria-hidden="true">
</i>
</button>
</th>
<th scope="col">Estado</th>
<th scope="col" style="text-align:right">Acções</th>
                </tr>
</thead>
<tbody>
                @foreach($products as $product)
                    <tr wire:key="product-{{ $product->id }}">
                        <td>
<div class="product-article">
<span class="product-avatar {{ $product->ProductType === 'S' ? 'service' : '' }}">
<i class="fas {{ $product->ProductType === 'S' ? 'fa-briefcase' : 'fa-cube' }}" aria-hidden="true">
</i>
</span>
<div>
<a class="product-name" href="{{ route('produtos.show', $product) }}">{{ $product->ProductDescription }}</a>
<div class="product-code">{{ $product->ProductCode }} · {{ $product->tipo?->name ?? $product->ProductType }}</div>
</div>
</div>
</td>
                        <td class="product-muted">{{ $product->grupo?->descricao ?? 'Sem categoria' }}</td>
                        <td>
<span class="product-money">{{ $product->price ? number_format($product->price->venda_sem_iva, 2, ',', '.') : '—' }}</span>@if($product->price)<span class="product-unit">Kz</span>
<div class="product-code">IVA {{ number_format($product->price->imposto, 0) }}%</div>@endif</td>
                        <td>
<span class="product-money">{{ $product->price ? number_format($product->price->venda, 2, ',', '.') : '—' }}</span>@if($product->price)<span class="product-unit">Kz</span>@endif</td>
                        <td>
<span class="product-badge {{ $product->status ? 'active' : 'inactive' }}">
<span class="product-dot">
</span>{{ $product->status ? 'Activo' : 'Inactivo' }}</span>
</td>
                        <td>
        <div class="product-actions" style="justify-content:flex-end">
            <a class="product-btn small" href="{{ route('produtos.show', $product) }}" aria-label="Ver {{ $product->ProductDescription }}">
                Ver artigo 
                <i class="fas fa-arrow-right" aria-hidden="true"></i>
            </a>
            @can('update', $product)
                <button type="button" class="product-btn small" wire:click="toggleStatus({{ $product->id }})" wire:confirm="{{ $product->status ? 'Desactivar este artigo?' : 'Activar este artigo?' }}" aria-label="{{ $product->status ? 'Desactivar' : 'Activar' }} {{ $product->ProductDescription }}" wire:loading.attr="disabled">
                    <i class="fas fa-power-off" aria-hidden="true">
                    </i>
                </button>
            @endcan
        </div>
    </td>
                    </tr>
                @endforeach
                </tbody>
</table>
            </div>
            <footer class="product-table-footer">{{ $products->links() }}</footer>
        @else
            <div class="product-empty">
                <span class="product-empty-icon">
                    <i class="fas {{ $hasFilters ? 'fa-search' : 'fa-box-open' }}" aria-hidden="true">
                    </i>
                </span>
                <h3>{{ $hasFilters ? 'Nenhum artigo corresponde à pesquisa' : 'O seu catálogo começa aqui' }}</h3>
                <p>{{ $hasFilters ? 'Experimente outro nome ou código, ou remova os filtros para ver todos os artigos.' : 'Adicione os serviços e produtos da sua empresa para organizar preços e preparar a facturação.' }}</p>@if($hasFilters)<button class="product-btn" wire:click="clearFilters">Limpar filtros</button>@else @can('create', \App\Models\Produto::class)<a class="product-btn primary" href="{{ route('produtos.create') }}">
                <i class="fas fa-plus" aria-hidden="true">
                </i> Criar primeiro artigo</a>
                @endcan 
                @endif
            </div>
        @endif
    </section>
</div>
