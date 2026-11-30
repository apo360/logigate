<?php

namespace App\Livewire\Produtos;

use App\Application\FacturacaoIntegracao\Actions\SincronizarProdutoFacturacaoAction;
use App\Application\FacturacaoIntegracao\DTOs\SincronizarProdutoFacturacaoDTO;
use App\Application\Integracoes\Services\IntegracaoResolverService;
use App\Domains\FacturacaoIntegracao\Exceptions\FacturacaoIntegracaoException;
use App\Domains\Integracoes\Enums\ProvedorIntegracaoEnum;
use App\Domains\Integracoes\Enums\TipoIntegracaoEnum;
use App\Domains\Integracoes\Exceptions\IntegracaoNaoConfiguradaException;
use App\Domains\Produtos\Actions\UpdateProdutoPriceAction;
use App\Domains\Produtos\Data\ProdutoPriceData;
use App\Livewire\Concerns\RequiresActiveEmpresa;
use App\Models\ProductPriceLogs;
use App\Models\Produto;
use App\Support\TenantContext;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    use RequiresActiveEmpresa;

    #[Locked]
    public int $produtoId;

    public bool $showPriceForm = false;

    public string $newPrice = '';

    public string $priceReason = '';

    public ?string $notice = null;

    public ?string $failure = null;

    public function mount(int $produtoId): void
    {
        $this->produtoId = $produtoId;
        Gate::authorize('view', $this->product());
    }

    private function product(): Produto
    {
        return Produto::with(['price.taxa', 'price.exemptionReason', 'grupo', 'tipo', 'externalMappings'])
            ->where('empresa_id', TenantContext::empresaId())->findOrFail($this->produtoId);
    }

    public function openPriceForm(): void
    {
        $produto = $this->product();
        Gate::authorize('update', $produto);
        $this->resetValidation();
        $this->newPrice = (string) ($produto->price?->venda ?? '');
        $this->priceReason = '';
        $this->showPriceForm = true;
    }

    public function savePrice(UpdateProdutoPriceAction $action): void
    {
        $produto = $this->product();
        Gate::authorize('update', $produto);
        $this->validate(['newPrice' => 'required|numeric|min:100', 'priceReason' => 'required|string|max:500'], [
            'newPrice.required' => 'Indique o novo preço.', 'newPrice.min' => 'O preço mínimo é 100 Kz.', 'priceReason.required' => 'Indique o motivo da alteração.',
        ]);
        abort_unless($produto->price, 422, 'O artigo ainda não tem preço configurado.');
        $action->execute($produto, ProdutoPriceData::fromArray(['new_price' => $this->newPrice, 'motivo' => $this->priceReason]), TenantContext::empresa());
        $saved = $this->product()->price;
        $this->notice = 'Preço actualizado para '.number_format((float) $saved->venda, 2, ',', '.').' Kz.';
        $this->failure = null;
        $this->showPriceForm = false;
    }

    public function synchronize(IntegracaoResolverService $resolver, SincronizarProdutoFacturacaoAction $action): void
    {
        $produto = $this->product();
        Gate::authorize('update', $produto);
        $this->notice = $this->failure = null;
        try {
            $integration = $resolver->resolveForEmpresaId((int) $produto->empresa_id, TipoIntegracaoEnum::Facturacao, ProvedorIntegracaoEnum::HongayetuFacturacao);
            $action->execute(SincronizarProdutoFacturacaoDTO::fromProduto($produto, $integration->id));
            $this->notice = 'Artigo sincronizado com a Facturação Hongayetu.';
        } catch (FacturacaoIntegracaoException|IntegracaoNaoConfiguradaException|LockTimeoutException|\InvalidArgumentException|\ValueError $exception) {
            $this->failure = 'Não foi possível sincronizar. Verifique o preço, o imposto e a configuração da integração.';
        }
    }

    public function render()
    {
        $produto = $this->product();
        Gate::authorize('view', $produto);
        $history = ProductPriceLogs::where('produto_id', $produto->id)->latest('id')->limit(20)->get();

        return view('livewire.produtos.show', compact('produto', 'history'));
    }
}
