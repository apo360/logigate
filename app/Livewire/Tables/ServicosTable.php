<?php

namespace App\Livewire\Tables;

use App\Domains\Produtos\Actions\ToggleProdutoStatusAction;
use App\Domains\Produtos\Queries\ProdutoTableQuery;
use App\Livewire\Concerns\RequiresActiveEmpresa;
use App\Models\ProductGroup;
use App\Models\ProductType;
use App\Models\Produto;
use App\Models\TaxTable;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class ServicosTable extends Component
{
    use RequiresActiveEmpresa, WithPagination;

    public string $search = '';

    public string $taxa = '';

    public string $productType = '';

    public string $status = '';

    public string $category = '';

    public string $sortField = 'created_at';

    public string $sortDirection = 'desc';

    public int $perPage = 15;

    protected $queryString = [
        'search' => ['except' => ''], 'taxa' => ['except' => ''],
        'productType' => ['except' => ''], 'status' => ['except' => ''],
        'category' => ['except' => ''], 'sortField' => ['except' => 'created_at'],
        'sortDirection' => ['except' => 'desc'], 'perPage' => ['except' => 15],
    ];

    public function updated($property): void
    {
        if (in_array($property, ['search', 'taxa', 'productType', 'status', 'category', 'perPage'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'taxa', 'productType', 'status', 'category']);
        $this->resetPage();
    }

    public function sortBy(string $field): void
    {
        if (! in_array($field, ['ProductCode', 'ProductDescription', 'created_at', 'price.venda'], true)) {
            return;
        }
        $this->sortDirection = $this->sortField === $field && $this->sortDirection === 'asc' ? 'desc' : 'asc';
        $this->sortField = $field;
        $this->resetPage();
    }

    public function toggleStatus(int $productId, ToggleProdutoStatusAction $action): void
    {
        $empresa = TenantContext::empresa();
        $product = Produto::where('empresa_id', $empresa->id)->findOrFail($productId);
        $action->execute($product, $empresa);
        session()->flash('productNotice', 'Estado do artigo actualizado.');
    }

    public function render()
    {
        Gate::authorize('viewAny', Produto::class);
        $empresa = TenantContext::empresa();
        abort_unless($empresa, 403);
        $products = app(ProdutoTableQuery::class)->paginate($empresa, [
            'search' => $this->search, 'taxa' => $this->taxa, 'productType' => $this->productType,
            'status' => $this->status, 'category' => $this->category,
            'sortField' => $this->sortField, 'sortDirection' => $this->sortDirection, 'perPage' => $this->perPage,
        ]);
        $summary = Produto::where('empresa_id', $empresa->id)->selectRaw(
            "COUNT(*) as total, SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) as active, SUM(CASE WHEN ProductType = 'S' THEN 1 ELSE 0 END) as services, SUM(CASE WHEN ProductType = 'P' THEN 1 ELSE 0 END) as products"
        )->first();

        return view('livewire.tables.servicos-table', [
            'products' => $products, 'summary' => $summary,
            'taxas' => TaxTable::orderByDesc('TaxPercentage')->get(), 'productTypes' => ProductType::orderBy('name')->get(),
            'categories' => ProductGroup::orderBy('descricao')->get(),
            'hasFilters' => $this->search !== '' || $this->taxa !== '' || $this->productType !== '' || $this->status !== '' || $this->category !== '',
        ]);
    }
}
