<div class="product-workspace">
    <header class="product-heading">
<div>
<div class="product-eyebrow">Catálogo comercial / {{ $produtoId ? 'Editar artigo' : 'Novo artigo' }}</div>
<h1>{{ $produtoId ? 'Editar serviço ou produto' : 'Um novo artigo no seu catálogo' }}</h1>
<p class="product-muted">{{ $produtoId ? 'Actualize a identificação e a apresentação do artigo.' : 'Defina os dados do artigo e o preço inicial. Os campos com * são obrigatórios.' }}</p>
</div>
<a href="{{ route('produtos.index') }}" class="product-btn">
<i class="fas fa-arrow-left" aria-hidden="true">
</i> Voltar ao catálogo</a>
</header>
    @if($errors->any())<div class="product-notice error" role="alert">Não foi possível guardar. Reveja os campos assinalados abaixo.@error('save')<div>{{ $message }}</div>@enderror</div>@endif
    <form wire:submit="save" novalidate>
        <div class="product-form-layout">
<div>
            <section class="product-panel">
<div class="product-panel-head">
<div>
<h2>
<span class="product-section-number">01</span> Identificação do artigo</h2>
<p class="product-muted">Como o artigo aparece no catálogo e nos documentos.</p>
</div>
</div>
<div class="product-panel-body product-form-grid">
                <div class="product-field wide">
<label for="article-name">Nome do serviço ou produto <span class="product-required">*</span>
</label>
<input id="article-name" class="product-input" type="text" wire:model.live.debounce.400ms="form.ProductDescription" maxlength="200" placeholder="Ex.: Despacho aduaneiro de importação" autocomplete="off" @error('form.ProductDescription') aria-invalid="true" @enderror>@error('form.ProductDescription')<p class="product-error">{{ $message }}</p>@enderror</div>
                <div class="product-field">
<label for="article-code">Código interno <span class="product-required">*</span>
</label>
<input id="article-code" class="product-input" wire:model="form.ProductCode" maxlength="60" placeholder="Ex.: SRV-001" autocomplete="off">
<small>Uma referência única dentro da sua empresa.</small>@error('form.ProductCode')<p class="product-error">{{ $message }}</p>@enderror</div>
                <div class="product-field">
<label for="article-type">Tipo de artigo <span class="product-required">*</span>
</label>
<select id="article-type" class="product-input" wire:model.live="form.ProductType">@foreach($types as $type)<option value="{{ $type->code }}">{{ $type->name }}</option>@endforeach</select>@error('form.ProductType')<p class="product-error">{{ $message }}</p>@enderror</div>
                <div class="product-field">
<label for="article-category">Categoria</label>
<select id="article-category" class="product-input" wire:model="form.ProductGroup">
<option value="">Sem categoria</option>@foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->descricao }}</option>@endforeach</select>@error('form.ProductGroup')<p class="product-error">{{ $message }}</p>@enderror</div>
                <div class="product-field">
<label for="article-barcode">Código de barras / referência adicional</label>
<input id="article-barcode" class="product-input" wire:model="form.ProductNumberCode" maxlength="100" placeholder="Opcional">@error('form.ProductNumberCode')<p class="product-error">{{ $message }}</p>@enderror</div>
            </div>
</section>
            @unless($produtoId)
            <section class="product-panel">
<div class="product-panel-head">
<div>
<h2>
<span class="product-section-number">02</span> Preço e imposto</h2>
<p class="product-muted">O preço de venda é o valor final, com IVA incluído.</p>
</div>
</div>
<div class="product-panel-body product-form-grid">
                <div class="product-field">
<label for="article-cost">Preço de custo · Kz <span class="product-required">*</span>
</label>
<input id="article-cost" class="product-input" type="number" min="0" step="0.01" inputmode="decimal" wire:model="form.custo">@error('form.custo')<p class="product-error">{{ $message }}</p>@enderror</div>
                <div class="product-field">
<label for="article-price">Preço de venda · Kz <span class="product-required">*</span>
</label>
<input id="article-price" class="product-input" type="number" min="100" step="0.01" inputmode="decimal" wire:model.live.debounce.400ms="form.venda" placeholder="0,00">
<small>IVA incluído. Preço mínimo: 100 Kz.</small>@error('form.venda')<p class="product-error">{{ $message }}</p>@enderror</div>
                <div class="product-field">
<label for="article-tax">Imposto <span class="product-required">*</span>
</label>
<select id="article-tax" class="product-input" wire:model.live="form.taxID">
<option value="">Seleccionar imposto</option>@foreach($taxas as $item)<option value="{{ $item->id }}">{{ $item->Description }} · {{ number_format($item->TaxPercentage, 0) }}%</option>@endforeach</select>@error('form.taxID')<p class="product-error">{{ $message }}</p>@enderror</div>
                <div class="product-field">
<label for="article-unit">Unidade de medida <span class="product-required">*</span>
</label>
<select id="article-unit" class="product-input" wire:model="form.unidade">@foreach(['UN' => 'Unidade', 'KG' => 'Quilograma', 'L' => 'Litro', 'H' => 'Hora', 'M' => 'Metro'] as $code => $label)<option value="{{ $code }}">{{ $label }} ({{ $code }})</option>@endforeach</select>@error('form.unidade')<p class="product-error">{{ $message }}</p>@enderror</div>
                @if($tax && (float) $tax->TaxPercentage === 0.0)<div class="product-field wide">
<label for="article-exemption">Motivo de isenção / não sujeição <span class="product-required">*</span>
</label>
<select id="article-exemption" class="product-input" wire:model="form.reasonID">
<option value="">Seleccionar motivo</option>@foreach($reasons as $reason)<option value="{{ $reason->id }}">{{ $reason->code }} — {{ $reason->name }}</option>@endforeach</select>@error('form.reasonID')<p class="product-error">{{ $message }}</p>@enderror</div>@endif
                <div class="product-field">
<label for="article-deductible">IVA dedutível · %</label>
<input id="article-deductible" class="product-input" type="number" min="0" max="100" step="0.01" wire:model="form.dedutivel_iva" placeholder="Opcional">@error('form.dedutivel_iva')<p class="product-error">{{ $message }}</p>@enderror</div>
            </div>
</section>
            @else<div class="product-note" style="margin-bottom:20px">
<i class="fas fa-info-circle" aria-hidden="true">
</i> Para alterar o preço, utilize <strong>Actualizar preço</strong> nos detalhes do artigo. A alteração ficará registada no histórico.</div>@endunless
            <section class="product-panel">
<div class="product-panel-head">
<div>
<h2>
<span class="product-section-number">{{ $produtoId ? '02' : '03' }}</span> Apresentação</h2>
<p class="product-muted">Adicione uma imagem para identificar o artigo.</p>
</div>
</div>
<div class="product-panel-body">
<div class="product-upload">
<label for="article-image" class="product-muted">Imagem do artigo · JPG, PNG ou WebP, até 2 MB</label>
<input id="article-image" type="file" wire:model="image" accept="image/jpeg,image/png,image/webp" style="display:block;margin-top:12px">
<span wire:loading wire:target="image" class="product-muted">A carregar imagem…</span>@error('image')<p class="product-error">{{ $message }}</p>@enderror</div>
</div>
</section>
        </div>
<aside class="product-preview">
<div class="product-panel">
<div class="product-preview-title">Pré-visualização do artigo</div>
<div class="product-preview-body">
<span class="product-avatar {{ $form['ProductType'] === 'S' ? 'service' : '' }}" style="width:64px;height:64px;font-size:23px">@if($image instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile && in_array(strtolower($image->getClientOriginalExtension()), ['jpg', 'jpeg', 'png', 'webp']) && !$errors->has('image'))<img src="{{ $image->temporaryUrl() }}" alt="Pré-visualização da imagem">@elseif($currentImage)<img src="{{ asset('storage/'.$currentImage) }}" alt="Imagem actual do artigo">@else<i class="fas {{ $form['ProductType'] === 'S' ? 'fa-briefcase' : 'fa-cube' }}" aria-hidden="true">
</i>@endif</span>
<h3>{{ $form['ProductDescription'] ?: 'Nome do artigo' }}</h3>
<p class="product-muted">{{ $form['ProductType'] === 'S' ? 'Serviço' : 'Produto / outro artigo' }}</p>@unless($produtoId)<hr class="product-divider">
<div class="product-muted">Preço de venda</div>
<div class="product-price-total">{{ number_format($venda, 2, ',', '.') }} <span class="product-unit">Kz</span>
</div>
<div class="product-breakdown">
<span>Preço sem IVA</span>
<strong>{{ number_format($net, 2, ',', '.') }} Kz</strong>
</div>
<div class="product-breakdown">
<span>IVA {{ number_format($tax?->TaxPercentage ?? 0, 0) }}%</span>
<strong>{{ number_format($taxAmount, 2, ',', '.') }} Kz</strong>
</div>@endunless<hr class="product-divider">
<p class="product-note">{{ $produtoId ? 'As alterações são guardadas no artigo da empresa activa.' : 'O artigo será criado como activo. Poderá geri-lo e sincronizá-lo com a facturação na página de detalhes.' }}</p>
</div>
</div>
</aside>
</div>
        <footer class="product-form-footer">
<p class="product-muted">{{ $produtoId ? 'Os documentos já emitidos mantêm os seus dados originais.' : 'O preço final respeita as regras de preço da sua empresa.' }}</p>
<div class="product-actions">
<a class="product-btn" href="{{ $produtoId ? route('produtos.show', $produtoId) : route('produtos.index') }}">Cancelar</a>
<button class="product-btn primary" type="submit" wire:loading.attr="disabled" wire:target="save,image">
<span wire:loading.remove wire:target="save">
<i class="fas fa-check" aria-hidden="true">
</i> {{ $produtoId ? 'Guardar alterações' : 'Criar artigo' }}</span>
<span wire:loading wire:target="save">A guardar…</span>
</button>
</div>
</footer>
    </form>
</div>
