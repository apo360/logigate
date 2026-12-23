<?php

namespace App\Http\Controllers;

use App\Application\FacturacaoIntegracao\Actions\SincronizarProdutoFacturacaoAction;
use App\Application\FacturacaoIntegracao\DTOs\SincronizarProdutoFacturacaoDTO;
use App\Application\Integracoes\Services\IntegracaoResolverService;
use App\Domains\FacturacaoIntegracao\Exceptions\FacturacaoIntegracaoException;
use App\Domains\Integracoes\Enums\ProvedorIntegracaoEnum;
use App\Domains\Integracoes\Enums\TipoIntegracaoEnum;
use App\Domains\Integracoes\Exceptions\IntegracaoNaoConfiguradaException;
use App\Domains\Produtos\Actions\CreateProdutoAction;
use App\Domains\Produtos\Actions\DeleteProdutoAction;
use App\Domains\Produtos\Actions\ToggleProdutoStatusAction;
use App\Domains\Produtos\Actions\UpdateProdutoAction;
use App\Domains\Produtos\Actions\UpdateProdutoPriceAction;
use App\Domains\Produtos\Data\ProdutoFormData;
use App\Domains\Produtos\Data\ProdutoPriceData;
use App\Http\Requests\ServicoProdutoPriceRequest;
use App\Http\Requests\ServicoProdutoRequest;
use App\Models\Produto;
use App\Models\TaxTable;
use App\Services\ProdutoPriceService;
use App\Services\ProdutoService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ProdutoController extends AuthenticatedController
{
    public function sincronizarFacturacao(
        Produto $produto,
        IntegracaoResolverService $resolver,
        SincronizarProdutoFacturacaoAction $action,
    ) {
        $this->authorize('update', $produto);
        abort_unless((int) $produto->empresa_id === (int) $this->empresa->id, 403);

        try {
            $integracao = $resolver->resolveForEmpresaId(
                (int) $this->empresa->id,
                TipoIntegracaoEnum::Facturacao,
                ProvedorIntegracaoEnum::HongayetuFacturacao,
            );
            $dto = SincronizarProdutoFacturacaoDTO::fromProduto($produto, $integracao->id);
            $action->execute($dto);
        } catch (\InvalidArgumentException|\ValueError $exception) {
            return back()->with('error', 'Verifique o tipo, preço e imposto do produto/serviço antes de sincronizar.');
        } catch (IntegracaoNaoConfiguradaException|FacturacaoIntegracaoException $exception) {
            return back()->with('error', 'Não foi possível sincronizar. Verifique a integração de facturação e os seus registos.');
        } catch (LockTimeoutException $exception) {
            return back()->with('error', 'Este artigo já está a ser sincronizado. Tente novamente dentro de instantes.');
        }

        return back()->with('status', 'Produto/Serviço sincronizado com a Facturação Hongayetu.');
    }

    protected ProdutoService $productService;

    protected ProdutoPriceService $priceService;

    public function __construct(ProdutoService $productService, ProdutoPriceService $priceService)
    {
        parent::__construct();

        $this->productService = $productService;
        $this->priceService = $priceService;
    }

    /**
     * Listagem
     */
    public function index()
    {
        $this->authorize('viewAny', Produto::class);
        return view('service.list_service_produto');
    }

    /**
     * Formulário de criação
     */
    public function create()
    {
        $this->authorize('create', Produto::class);
        return view('service.create_service');
    }

    /**
     * Store (com lógica 100% movida para Services + Observers)
     */
    public function store(
        ServicoProdutoRequest $request,
        ServicoProdutoPriceRequest $priceRequest,
        CreateProdutoAction $action
    ) {
        $action->execute(
            ProdutoFormData::fromArray($request->validated()),
            ProdutoPriceData::fromArray($priceRequest->validated()),
            $this->empresa
        );

        return redirect()->route('produtos.index')->with('status', 'Produto/Serviço Criado com Sucesso');
    }

    /**
     * Show (API)
     */
    public function show(Produto $produto)
    {
        $this->authorize('view', $produto);
        return view('service.show_service', compact('produto'));
    }

    /**
     * Editar
     */
    public function edit($id)
    {
        $produto = Produto::where('empresa_id', $this->empresa->id)->findOrFail($id);
        $this->authorize('update', $produto);
        return view('service.edit_service', compact('produto'));
    }

    /**
     * Update refatorado
     */
    public function update(ServicoProdutoRequest $request, Produto $produto, UpdateProdutoAction $action)
    {
        $action->execute(
            $produto,
            ProdutoFormData::fromArray($request->validated()),
            $this->empresa
        );

        return redirect()->back()
            ->with('success', 'Produto/Serviço atualizado com sucesso');
    }

    /**
     * Eliminar Produto
     */
    public function destroy(Produto $produto, DeleteProdutoAction $action)
    {
        $action->execute($produto, $this->empresa);

        return redirect()->back()->with('status', 'Produto/Serviço desativado.');
    }

    /**
     * Export CSV
     */
    public function export()
    {
        $this->authorize('viewAny', Produto::class);

        return $this->productService->exportCSV();
    }

    /**
     * Import CSV
     */
    public function import()
    {
        $this->authorize('create', Produto::class);

        return $this->productService->importCSV(request());
    }

    /**
     * Relatórios
     */
    public function report()
    {
        $this->authorize('viewAny', Produto::class);

        return view('produtos.reports', [
            'topSellingProducts' => $this->productService->getTopSellingProducts(),
        ]);
    }

    /**
     * Atualizar estado (ativo/inativo)
     */
    public function updateStatus($id, ToggleProdutoStatusAction $action)
    {
        $produto = Produto::findOrFail($id);
        $action->execute($produto, $this->empresa);

        return redirect()->back()->with('status', 'Estado alterado.');
    }

    /**
     * Atualizar preço (formulário)
     */
    public function showUpdatePriceForm(Produto $produto)
    {
        $this->authorize('update', $produto);
        abort_unless((int) $produto->empresa_id === (int) $this->empresa->id, 403);

        return view('service.update_price', [
            'produto' => $produto,
            'taxas' => TaxTable::orderBy('TaxPercentage', 'desc')->get(),
            'temUsoFiscal' => false, // Ajuste conforme necessário
        ]);
        // return redirect()->back()->with('status', 'Estado alterado.');
    }

    /**
     * Atualizar preço (lógica)
     */
    public function updatePrice(Request $request, Produto $produto, UpdateProdutoPriceAction $action)
    {
        $this->authorize('update', $produto);
        // Validação
        $request->validate([
            'new_price' => 'required|numeric|min:0.01',
            'motivo' => 'nullable|string|max:500',
            'notificar' => 'nullable|in:0,1',
            'observacoes' => 'nullable|string|max:1000',
        ]);

        // Normaliza o array estruturado para o service
        $data = $request->only(['new_price', 'motivo', 'notificar', 'observacoes']);

        try {
            // Fluxo completo de atualização de preço
            $action->execute($produto, ProdutoPriceData::fromArray($data), $this->empresa);

        } catch (\Exception $e) {

            // Log de erro
            Log::error('Erro ao atualizar preço do produto', [
                'produto_id' => $produto->id,
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->back()
                ->with('error', 'Ocorreu um erro ao atualizar o preço do produto.');
        }

        return redirect()
            ->route('produtos.show', $produto->id)
            ->with('status', 'Preço atualizado com sucesso.');
    }
}
