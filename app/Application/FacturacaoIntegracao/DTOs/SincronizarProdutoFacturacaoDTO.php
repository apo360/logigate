<?php

namespace App\Application\FacturacaoIntegracao\DTOs;

use App\Domains\Produtos\Enums\ProdutoTipoEnum;
use App\Domains\Produtos\Services\ProdutoPriceRules;
use App\Models\Produto;
use InvalidArgumentException;

final readonly class SincronizarProdutoFacturacaoDTO
{
    public function __construct(
        public int $empresaId,
        public int $empresaIntegracaoId,
        public int $produtoId,
        public string $nome,
        public float $preco,
        public ProdutoTipoEnum $tipo,
        public float $taxa,
        public int $tipoTaxa,
        public ?string $codigo = null,
        public ?string $texto = null,
        public ?int $categoriaExternaId = null,
        public ?string $unidadeMedida = null,
        public ?string $motivo = null,
    ) {
        if ($empresaId < 1 || $empresaIntegracaoId < 1 || $produtoId < 1 || trim($nome) === ''
            || ! is_finite($preco) || $preco < 0 || ! is_finite($taxa) || $taxa < 0
            || ! in_array($tipoTaxa, [0, 1, 2], true)
            || ($tipoTaxa !== 0 && $taxa !== 0.0)
            || ($categoriaExternaId !== null && $categoriaExternaId < 1)) {
            throw new InvalidArgumentException('Dados inválidos para sincronização do produto/serviço.');
        }
    }

    public static function fromProduto(Produto $produto, int $empresaIntegracaoId): self
    {
        // Reload the persisted price; a previously loaded relation may be stale.
        $price = $produto->price()->with(['taxa', 'exemptionReason'])->first();
        if (! $price || ! $price->taxa || ($price->venda_sem_iva === null && $price->venda === null)
            || $price->taxa->TaxPercentage === null) {
            throw new InvalidArgumentException('Configure o preço e o imposto antes de sincronizar.');
        }
        $tipoTaxa = match (strtoupper((string) $price->taxa->TaxCode)) {
            'ISE' => 1,
            'NS' => 2,
            'NOR', 'RED', 'INT', 'OUT' => 0,
            default => throw new InvalidArgumentException('Código de imposto não suportado na sincronização.'),
        };
        $taxa = (float) $price->taxa->TaxPercentage;

        return new self(
            empresaId: (int) $produto->empresa_id,
            empresaIntegracaoId: $empresaIntegracaoId,
            produtoId: (int) $produto->id,
            nome: (string) $produto->ProductDescription,
            preco: $price->venda_sem_iva !== null ? (float) $price->venda_sem_iva
                : (new ProdutoPriceRules)->vendaSemIva((float) $price->venda, $taxa),
            tipo: ProdutoTipoEnum::from((string) $produto->ProductType),
            taxa: $taxa,
            tipoTaxa: $tipoTaxa,
            codigo: $produto->ProductCode,
            unidadeMedida: $price->unidade,
            motivo: $price->exemptionReason?->code,
        );
    }
}
