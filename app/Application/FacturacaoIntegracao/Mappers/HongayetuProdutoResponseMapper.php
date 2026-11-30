<?php

namespace App\Application\FacturacaoIntegracao\Mappers;

final class HongayetuProdutoResponseMapper
{
    public function extractExternalProductId(array $response): ?int
    {
        // codigo/codigo_id are business codes, never the remote numeric ID.
        foreach (['data.id', 'data.produto.id', 'data.servico.id', 'id'] as $path) {
            $id = filter_var(data_get($response, $path), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id !== false) {
                return $id;
            }
        }

        return null;
    }

    public function data(array $response): array
    {
        $data = data_get($response, 'data.produto') ?? data_get($response, 'data.servico') ?? ($response['data'] ?? $response);

        return is_array($data) ? $data : [];
    }
}
