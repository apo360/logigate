<?php

namespace App\Observers;

use App\Models\ProductPrice;
use App\Models\ProductPriceLogs;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class ProductPriceObserver
{
    /**
     * Antes de criar um novo preço.
     */
    public function creating(ProductPrice $price)
    {
        // Cálculo automático
        $this->calculateFields($price);

        // Garantir apenas 1 preço ativo
        // $this->deactivateOtherPrices($price);

        // Log
        Log::info("Criando novo preço para o produto {$price->fk_product}", [
            'user' => Auth::id(),
            'dados' => $price->toArray(),
        ]);
    }

    /**
     * Após criar: salvar histórico
     */
    public function created(ProductPrice $price)
    {
        $this->saveHistory($price, 'created');
    }

    /**
     * Antes de atualizar
     */
    public function updating(ProductPrice $price)
    {
        // Se preços mudaram, recalcular
        $this->calculateFields($price);

        // Garantir apenas 1 preço ativo
        $this->deactivateOtherPrices($price);

        // Log de antes/depois
        Log::info("Atualizando preço do produto {$price->fk_product}", [
            'user' => Auth::id(),
            'antes' => $price->getOriginal(),
            'depois' => $price->getDirty(),
        ]);
    }

    /**
     * Após atualizar → salvar histórico
     */
    public function updated(ProductPrice $price)
    {
        $this->saveHistory($price, 'updated');
    }

    /**
     * Cálculo automático de IVA, preço sem IVA, lucro etc.
     */
    private function calculateFields(ProductPrice $price)
    {
        // imposto = venda * (taxID/100)
        $price->venda_sem_iva = (new \App\Domains\Produtos\Services\ProdutoPriceRules())->vendaSemIva((float) $price->venda, $price->imposto);
        $price->taxAmount = round((float) $price->venda - $price->venda_sem_iva, 2);

        // venda sem iva
        // The sale price already includes VAT; use the shared domain rule above.

        // lucro = venda - custo
        $price->lucro = $price->venda - $price->custo;

        // Se for IVA dedutível
        if ($price->dedutivel_iva === null) {
            $price->dedutivel_iva = 0;
        }
    }

    /**
     * Garantir apenas 1 preço ativo
     * Aqui assumimos que "status = 1" significa ativo
     */
    private function deactivateOtherPrices(ProductPrice $price)
    {
        if ($price->ativo ?? true) { // se ativo
            ProductPrice::where('fk_product', $price->fk_product)
                ->where('id', '!=', $price->id ?? 0)
                ->update(['ativo' => false]);
        }
    }

    /**
     * Após deletar → salvar histórico
     */
    public function deleted(ProductPrice $price)
    {
        $this->saveHistory($price, 'deleted');
    }

    /**
     * Histórico de alterações de Preços
     */
    private function saveHistory(ProductPrice $price, $action)
    {
        $oldPrice = (float) ($price->getOriginal('venda') ?? 0);
        $newPrice = (float) ($price->venda ?? 0);
        $variacao = $oldPrice > 0 ? (($newPrice - $oldPrice) / $oldPrice) * 100 : 0;

        ProductPriceLogs::create([
            'produto_id' => $price->fk_product,
            'old_price' => $oldPrice,
            'new_price' => $newPrice,
            'variacao' => $variacao,
            'motivo' => (string) ($price->motivo_alteracao ?? $action),
            'user_id' => Auth::id(),
            'ia_impacto' => 'Sem mudança',
            'ia_reavaliacao' => now()->addDays(30),
        ]);
    }

    /**
     * Cálculo dos preços em modo servidor
     */
    private function calculatePrices(ProductPrice $product)
    {
        $custo = floatval($product->custo);
        $margem = floatval($product->lucro);
        $venda = floatval($product->venda);
        $taxType = $product->taxa_iva;

        // Calcular venda a partir do custo e margem se não estiver preenchido
        if ($custo > 0 && $margem > 0) {
            $venda = $custo + ($custo * ($margem / 100));
            $product->venda = $venda;
        }

        // Buscar percentagem da taxa de IVA associada
        if ($product->relationLoaded('tax')) {
            $iva = floatval($product->tax->TaxPercentage ?? 0);
        } else {
            $iva = floatval(optional($product->tax)->TaxPercentage ?? 0);
        }

        // Preço sem IVA
        if ($venda > 0 && $iva >= 0) {
            $product->venda_sem_iva = $venda / (1 + $iva / 100);
        }
    }
}
