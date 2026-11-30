<?php

namespace App\Livewire\Produtos;

use App\Domains\Produtos\Actions\CreateProdutoAction;
use App\Domains\Produtos\Actions\UpdateProdutoAction;
use App\Domains\Produtos\Data\ProdutoFormData;
use App\Domains\Produtos\Data\ProdutoPriceData;
use App\Domains\Produtos\Services\ProdutoPriceRules;
use App\Livewire\Concerns\RequiresActiveEmpresa;
use App\Models\ProductExemptionReason;
use App\Models\ProductGroup;
use App\Models\ProductType;
use App\Models\Produto;
use App\Models\TaxTable;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class Form extends Component
{
    use RequiresActiveEmpresa, WithFileUploads;

    #[Locked]
    public ?int $produtoId = null;

    public $image;

    public array $form = [
        'ProductType' => 'S', 'ProductCode' => '', 'ProductDescription' => '', 'ProductNumberCode' => '',
        'ProductGroup' => '', 'status' => 1, 'unidade' => 'UN', 'custo' => '0', 'venda' => '',
        'taxID' => '', 'reasonID' => '', 'dedutivel_iva' => '',
    ];

    public function mount(?int $produtoId = null): void
    {
        $this->produtoId = $produtoId;
        if ($produtoId) {
            $produto = $this->product();
            Gate::authorize('update', $produto);
            foreach (['ProductType', 'ProductCode', 'ProductDescription', 'ProductNumberCode', 'ProductGroup', 'status'] as $field) {
                $this->form[$field] = $produto->$field ?? '';
            }
        } else {
            Gate::authorize('create', Produto::class);
        }
    }

    private function product(): Produto
    {
        return Produto::where('empresa_id', TenantContext::empresaId())->findOrFail($this->produtoId);
    }

    public function updatedImage(): void
    {
        $this->validateOnly('image', ['image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048']);
    }

    public function save(CreateProdutoAction $create, UpdateProdutoAction $update)
    {
        $empresa = TenantContext::empresa();
        abort_unless($empresa, 403);
        $produto = $this->produtoId ? $this->product() : null;
        $produto ? Gate::authorize('update', $produto) : Gate::authorize('create', Produto::class);
        if ($produto && ! $produto->status) {
            $this->addError('save', 'Active o artigo no catálogo antes de alterar os seus dados.');

            return;
        }
        $this->form['ProductCode'] = trim($this->form['ProductCode']);
        $this->form['ProductDescription'] = trim($this->form['ProductDescription']);
        $rules = [
            'form.ProductType' => ['required', Rule::in(['P', 'S', 'O', 'E', 'I'])],
            'form.ProductCode' => ['required', 'string', 'max:60', Rule::unique('produtos', 'ProductCode')->where('empresa_id', $empresa->id)->ignore($this->produtoId)],
            'form.ProductDescription' => 'required|string|max:200', 'form.ProductNumberCode' => 'nullable|string|max:100',
            'form.ProductGroup' => 'nullable|integer|exists:product_groups,id', 'form.status' => 'required|in:0,1',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ];
        if (! $produto) {
            $rules += [
                'form.unidade' => 'required|in:UN,KG,L,H,M', 'form.custo' => 'required|numeric|min:0', 'form.venda' => 'required|numeric|min:100',
                'form.taxID' => 'required|integer|exists:tax_tables,id', 'form.reasonID' => 'nullable|integer|exists:product_exemption_reasons,id',
                'form.dedutivel_iva' => 'nullable|numeric|min:0|max:100',
            ];
        }
        $validated = $this->validate($rules, [
            'required' => 'Preencha este campo.', 'unique' => 'Este código já existe na empresa.',
            'form.venda.min' => 'O preço de venda deve ser pelo menos 100 Kz.', 'image.max' => 'A imagem deve ter no máximo 2 MB.',
        ]);
        $attributes = $validated['form'];
        $attributes['imagem_path'] = $produto?->imagem_path;
        $tax = ! $produto ? TaxTable::findOrFail($this->form['taxID']) : null;
        if ($tax && (float) $tax->TaxPercentage === 0.0 && empty($this->form['reasonID'])) {
            $this->addError('form.reasonID', 'Seleccione o motivo de isenção ou não sujeição.');

            return;
        }
        $newPath = $this->image?->store('produtos/'.$empresa->id, 'public');
        if ($newPath) {
            $attributes['imagem_path'] = $newPath;
        }
        try {
            $produtoData = ProdutoFormData::fromArray($attributes);
            if ($produto) {
                $produto = $update->execute($produto, $produtoData, $empresa);
            } else {
                $attributes['imposto'] = (float) $tax->TaxPercentage;
                $attributes['reasonID'] = (float) $tax->TaxPercentage === 0.0 ? $attributes['reasonID'] : null;
                $produto = $create->execute($produtoData, ProdutoPriceData::fromArray($attributes), $empresa);
            }
        } catch (\RuntimeException $exception) {
            if ($newPath) {
                Storage::disk('public')->delete($newPath);
            }
            $this->addError('save', 'Não foi possível guardar. Verifique se o artigo está activo e se o código e tipo podem ser alterados.');

            return;
        }
        session()->flash('status', 'Artigo '.($this->produtoId ? 'actualizado' : 'criado').' com sucesso.');

        return $this->redirectRoute('produtos.show', $produto);
    }

    public function render()
    {
        $this->produtoId ? Gate::authorize('update', $this->product()) : Gate::authorize('create', Produto::class);
        $tax = TaxTable::find($this->form['taxID'] ?: 0);
        $venda = is_numeric($this->form['venda']) ? max(0, (float) $this->form['venda']) : 0;
        $net = (new ProdutoPriceRules)->vendaSemIva($venda, $tax?->TaxPercentage ?? 0);

        return view('livewire.produtos.form', [
            'types' => ProductType::all(), 'categories' => ProductGroup::orderBy('descricao')->get(),
            'taxas' => TaxTable::orderByDesc('TaxPercentage')->get(), 'reasons' => ProductExemptionReason::orderBy('code')->get(),
            'tax' => $tax, 'net' => $net, 'venda' => $venda, 'taxAmount' => round($venda - $net, 2), 'currentImage' => $this->produtoId ? $this->product()->imagem_path : null,
        ]);
    }
}
