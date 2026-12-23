<?php

namespace App\Application\FacturacaoIntegracao\Actions;

use App\Application\FacturacaoIntegracao\DTOs\SincronizarProdutoFacturacaoDTO;
use App\Application\FacturacaoIntegracao\Mappers\HongayetuProdutoResponseMapper;
use App\Application\FacturacaoIntegracao\Mappers\ProdutoToHongayetuPayloadMapper;
use App\Application\FacturacaoIntegracao\Services\ExternalApiLogService;
use App\Domains\FacturacaoIntegracao\Clients\HongayetuFacturacaoClientInterface;
use App\Domains\FacturacaoIntegracao\Exceptions\FacturacaoIntegracaoException;
use App\Domains\FacturacaoIntegracao\Exceptions\FacturaExternaFalhouException;
use App\Domains\Integracoes\Enums\EstadoIntegracaoEnum;
use App\Domains\Integracoes\Enums\ProvedorIntegracaoEnum;
use App\Domains\Integracoes\Enums\TipoIntegracaoEnum;
use App\Domains\Produtos\Enums\ProdutoTipoEnum;
use App\Models\EmpresaIntegracao;
use App\Models\ExternalProductMapping;
use App\Models\Produto;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Throwable;

final readonly class SincronizarProdutoFacturacaoAction
{
    public function __construct(
        private HongayetuFacturacaoClientInterface $client,
        private ProdutoToHongayetuPayloadMapper $mapper,
        private HongayetuProdutoResponseMapper $responseMapper,
        private ExternalApiLogService $logs,
    ) {}

    public function execute(SincronizarProdutoFacturacaoDTO $dto): ExternalProductMapping
    {
        abort_unless(TenantContext::empresaId() === $dto->empresaId, 403);
        $produto = Produto::query()->where('empresa_id', $dto->empresaId)->findOrFail($dto->produtoId);
        Gate::authorize('update', $produto);
        if ($produto->ProductType !== $dto->tipo->value) {
            throw new FacturacaoIntegracaoException('O tipo do produto não corresponde ao artigo local.');
        }
        $integracao = EmpresaIntegracao::query()->where('empresa_id', $dto->empresaId)
            ->where('tipo', TipoIntegracaoEnum::Facturacao->value)
            ->where('provedor', ProvedorIntegracaoEnum::HongayetuFacturacao->value)
            ->where('estado', EstadoIntegracaoEnum::Activo->value)->findOrFail($dto->empresaIntegracaoId);

        // Serialize local attempts. The API does not document POST idempotency.
        $key = "product-sync:{$dto->empresaId}:{$integracao->id}:{$dto->produtoId}";

        return Cache::lock($key, 120)->block(5, fn () => $this->synchronize($dto, $integracao));
    }

    private function synchronize(SincronizarProdutoFacturacaoDTO $dto, EmpresaIntegracao $integracao): ExternalProductMapping
    {
        $mapping = ExternalProductMapping::query()->where('empresa_id', $dto->empresaId)
            ->where('empresa_integracao_id', $integracao->id)->where('produto_id', $dto->produtoId)
            ->where('provider', ExternalProductMapping::PROVIDER_HONGAYETU_FACTURACAO)->first();
        if ($mapping && $mapping->product_type !== $dto->tipo->value) {
            throw new FacturacaoIntegracaoException('Um artigo sincronizado não pode mudar entre produto e serviço.');
        }
        $payload = $this->mapper->map($dto, updating: $mapping !== null);
        if ($mapping && $payload == array_intersect_key($mapping->request_payload ?? [], $payload)) {
            return $mapping;
        }
        $service = $dto->tipo === ProdutoTipoEnum::Servico;
        $endpoint = $service ? '/facturacao/servicos' : '/facturacao/produtos';
        $method = $mapping ? 'PUT' : 'POST';
        if ($mapping) {
            $endpoint .= '/'.$mapping->external_product_id;
        }
        $startedAt = microtime(true);
        try {
            $config = $integracao->config ?? [];
            $credentials = $integracao->credentials();
            $response = $mapping
                ? ($service ? $this->client->actualizarServico($mapping->external_product_id, $payload, $config, $credentials)
                    : $this->client->actualizarProduto($mapping->external_product_id, $payload, $config, $credentials))
                : ($service ? $this->client->criarServico($payload, $config, $credentials)
                    : $this->client->criarProduto($payload, $config, $credentials));
            $externalId = $this->responseMapper->extractExternalProductId($response);
            if (($response['estado'] ?? '') !== 'ok' || ! $externalId
                || ($mapping && $externalId !== $mapping->external_product_id)) {
                throw new FacturaExternaFalhouException('Resposta inválida ao sincronizar produto/serviço.', ['response' => $response]);
            }
            $data = $this->responseMapper->data($response);
            // Stocked products can ignore PUT.preco; never mark a reported price mismatch as synced.
            if (array_key_exists('preco', $data)
                && (! is_numeric($data['preco']) || abs((float) $data['preco'] - $dto->preco) > 0.005)) {
                throw new FacturaExternaFalhouException('O preço retornado pela API não corresponde ao preço enviado. Verifique os lotes do artigo.', ['response' => $response]);
            }
            $mapping ??= new ExternalProductMapping([
                'empresa_id' => $dto->empresaId, 'empresa_integracao_id' => $integracao->id,
                'produto_id' => $dto->produtoId, 'provider' => ExternalProductMapping::PROVIDER_HONGAYETU_FACTURACAO,
                'product_type' => $dto->tipo->value,
            ]);
            $mapping->fill([
                'external_product_id' => $externalId,
                'external_product_name' => $data['nome'] ?? $dto->nome,
                'external_product_code' => $data['codigo_id'] ?? $data['codigo'] ?? $dto->codigo,
                'external_payload' => $data, 'request_payload' => $payload, 'response_payload' => $response,
                'synced_at' => now(), 'last_error' => null,
            ])->save();
            $this->logs->logSuccess(
                empresaId: $dto->empresaId, empresaIntegracaoId: $integracao->id,
                endpoint: $endpoint, method: $method, requestPayload: $payload, responsePayload: $response,
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            );

            return $mapping;
        } catch (Throwable $exception) {
            if ($mapping?->exists) {
                $mapping->update(['last_error' => 'Falha na sincronização. Consulte o registo da integração.']);
            }
            $this->logs->logFailure(
                empresaId: $dto->empresaId, empresaIntegracaoId: $integracao->id,
                endpoint: $endpoint, method: $method, requestPayload: $payload,
                responsePayload: $exception instanceof FacturacaoIntegracaoException ? $exception->context() : [],
                statusCode: is_int($exception->getCode()) && $exception->getCode() >= 100 && $exception->getCode() <= 599
                    ? $exception->getCode() : null,
                errorCode: class_basename($exception), errorMessage: $exception->getMessage(),
                durationMs: (int) round((microtime(true) - $startedAt) * 1000),
            );
            if ($exception instanceof FacturacaoIntegracaoException) {
                throw $exception;
            }
            throw new FacturaExternaFalhouException('Falha ao sincronizar produto/serviço com a Facturação Hongayetu.', [], 0, $exception);
        }
    }
}
