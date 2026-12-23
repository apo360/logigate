<?php

namespace App\Application\FacturacaoIntegracao\Mappers;

use App\Application\FacturacaoIntegracao\DTOs\SincronizarProdutoFacturacaoDTO;
use App\Domains\Produtos\Enums\ProdutoTipoEnum;

final class ProdutoToHongayetuPayloadMapper
{
    public function map(SincronizarProdutoFacturacaoDTO $dto, bool $updating = false): array
    {
        $payload = [
            'nome' => $dto->nome,
            'preco' => $dto->preco,
            'taxa' => $dto->taxa,
            'tipo_taxa' => $dto->tipoTaxa,
            'codigo' => $dto->codigo,
            'texto' => $dto->texto,
            // A local category ID is never an external category ID.
            'categoria_id' => $dto->categoriaExternaId,
        ];
        if (! $updating) {
            if ($dto->tipo === ProdutoTipoEnum::Produto) {
                $payload['unidade_medida'] = $dto->unidadeMedida;
            } else {
                $payload['motivo'] = $dto->motivo;
            }
        }

        return array_filter($payload, fn ($value) => $value !== null);
    }
}
