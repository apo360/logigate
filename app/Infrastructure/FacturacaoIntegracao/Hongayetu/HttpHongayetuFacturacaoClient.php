<?php

namespace App\Infrastructure\FacturacaoIntegracao\Hongayetu;

use App\Domains\FacturacaoIntegracao\Clients\HongayetuFacturacaoClientInterface;
use App\Domains\FacturacaoIntegracao\Exceptions\CredenciaisFacturacaoInvalidasException;
use App\Domains\FacturacaoIntegracao\Exceptions\FacturacaoIntegracaoException;
use App\Domains\FacturacaoIntegracao\Exceptions\FacturaExternaFalhouException;
use GuzzleHttp\Exception\RequestException;
use HongaYetu\LogigateSDK\Exceptions\LogigateException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Adapter for the official Logigate SDK and the application billing contract. */
class HttpHongayetuFacturacaoClient implements HongayetuFacturacaoClientInterface
{
    // Define a base URL padrão para a API do Hongayetu
    private const DEFAULT_BASE_URL = 'https://api.hongayetu.com/logigate/v1';

    // Construtor da classe, que recebe as configurações e credenciais da integração
    public function __construct(
        private readonly array $config = [],
        private readonly array $credenciais = [],
    ) {}

    public function verificarCredenciais(array $config, array $credenciais): array
    {
        return $this->send('post', '/auth/verificar', [], [], $config, $credenciais);
    }

    public function listarClientes(array $query = [], array $config = [], array $credenciais = []): array
    {
        return $this->send('get', '/facturacao/clientes', [], $query, $config, $credenciais);
    }

    public function criarCliente(array $payload, array $config = [], array $credenciais = []): array
    {
        return $this->send('post', '/facturacao/clientes', $payload, [], $config, $credenciais);
    }

    public function actualizarCliente(int $id, array $payload, array $config = [], array $credenciais = []): array
    {
        return $this->send('put', "/facturacao/clientes/{$id}", $payload, [], $config, $credenciais);
    }

    public function criarProduto(array $payload, array $config = [], array $credenciais = []): array
    {
        return $this->send('post', '/facturacao/produtos', $payload, [], $config, $credenciais, retry: false);
    }

    public function actualizarProduto(int $id, array $payload, array $config = [], array $credenciais = []): array
    {
        return $this->send('put', "/facturacao/produtos/{$id}", $payload, [], $config, $credenciais);
    }

    public function criarServico(array $payload, array $config = [], array $credenciais = []): array
    {
        return $this->send('post', '/facturacao/servicos', $payload, [], $config, $credenciais, retry: false);
    }

    public function actualizarServico(int $id, array $payload, array $config = [], array $credenciais = []): array
    {
        return $this->send('put', "/facturacao/servicos/{$id}", $payload, [], $config, $credenciais);
    }

    // Fim do bloco de métodos para interagir com a API do Hongayetu

    public function listarFacturas(array $query = [], array $config = [], array $credenciais = []): array
    {
        return $this->send('get', '/facturacao/facturas', [], $query, $config, $credenciais);
    }

    public function consultarFactura(int $id, array $config = [], array $credenciais = []): array
    {
        return $this->send('get', "/facturacao/facturas/{$id}", [], [], $config, $credenciais);
    }

    public function emitirFactura(array $payload, array $config = [], array $credenciais = []): array
    {
        $headers = [];

        if (isset($payload['idempotency_key'])) {
            $headers['Idempotency-Key'] = (string) $payload['idempotency_key'];
            unset($payload['idempotency_key']);
        }

        return $this->send('post', '/facturacao/facturas/emitir', $payload, [], $config, $credenciais, $headers);
    }

    // Metódo para obter o PDF de uma factura, com opção de retorno em base64 ou como arquivo binário.
    public function obterPdfFactura(int $id, bool $base64 = true, array $config = [], array $credenciais = []): array|string
    {
        $sdk = $this->sdk($config, $credenciais);
        if ($base64) {
            return $this->sdkResult(fn () => $sdk->facturas()->pdf($id));
        }
        try {
            $response = new Response($sdk->pdfBinario($id));
        } catch (RequestException $error) {
            if (! $error->hasResponse()) {
                throw $error;
            }
            $response = new Response($error->getResponse());
        }
        if ($response->successful() && ! str_contains((string) $response->header('Content-Type'), 'json')) {
            return $response->body();
        }

        return $this->normalize($response);
    }

    public function anularFactura(int $id, array $payload, array $config = [], array $credenciais = []): array
    {
        return $this->send('post', "/facturacao/facturas/{$id}/anular", $payload, [], $config, $credenciais);
    }

    public function listarBancos(array $query = [], array $config = [], array $credenciais = []): array
    {
        return $this->send('get', '/geral/bancos', [], $query, $config, $credenciais);
    }

    public function listarEstabelecimentos(array $query = [], array $config = [], array $credenciais = []): array
    {
        return $this->send('get', '/geral/estabelecimentos', [], $query, $config, $credenciais);
    }
    // Fim do bloco de métodos para interagir com facturas

    private function send(
        string $method,
        string $path,
        array $payload = [],
        array $query = [],
        array $config = [],
        array $credenciais = [],
        array $headers = [],
        bool $retry = true,
    ): array {
        $sdk = $this->sdk($config, $credenciais, $retry, $headers);

        return $this->sdkResult(fn () => match (true) {
            $path === '/auth/verificar' => $sdk->auth()->verificar(),
            $path === '/facturacao/clientes' && $method === 'get' => $sdk->clientes()->listar($query),
            $path === '/facturacao/clientes' => $sdk->clientes()->criar($payload),
            $path === '/facturacao/produtos' => $sdk->produtos()->criar($payload),
            $path === '/facturacao/servicos' => $sdk->servicos()->criar($payload),
            $path === '/facturacao/facturas' => $sdk->facturas()->listar($query),
            $path === '/facturacao/facturas/emitir' => $sdk->facturas()->emitir($payload),
            $path === '/geral/estabelecimentos' => $sdk->estabelecimentos()->listar($query),
            preg_match('#^/facturacao/clientes/(\d+)$#', $path, $match) === 1 => $sdk->clientes()->actualizar((int) $match[1], $payload),
            preg_match('#^/facturacao/produtos/(\d+)$#', $path, $match) === 1 => $sdk->produtos()->actualizar((int) $match[1], $payload),
            preg_match('#^/facturacao/servicos/(\d+)$#', $path, $match) === 1 => $sdk->servicos()->actualizar((int) $match[1], $payload),
            preg_match('#^/facturacao/facturas/(\d+)$#', $path, $match) === 1 => $sdk->facturas()->ver((int) $match[1]),
            $method === 'get' => $sdk->get($path, $query),
            $method === 'put' => $sdk->put($path, $payload),
            default => $sdk->post($path, $payload),
        });
    }

    private function sdk(array $config, array $credenciais, bool $retry = true, array $headers = []): LaravelLogigateClient
    {
        $resolved = $this->resolveConfig($config);
        $credentials = $this->resolveCredenciais($credenciais);
        $token = $credentials['api_token'] ?? $credentials['api_key'] ?? null;
        if (! is_string($token) || trim($token) === '') {
            throw new CredenciaisFacturacaoInvalidasException('Token/API key da integração de facturação não configurado.');
        }
        $url = rtrim((string) ($resolved['api_url'] ?? ''), '/');
        if ($url === '') {
            throw new CredenciaisFacturacaoInvalidasException('API URL da integração de facturação não configurada.');
        }
        if (! empty($resolved['host_header'])) {
            $headers['Host'] = $resolved['host_header'];
        }

        return new LaravelLogigateClient($token, $url, max(1, (int) ($resolved['timeout'] ?? 15)),
            $this->request($config, $credenciais, $retry), $headers);
    }

    private function sdkResult(callable $operation): array
    {
        try {
            $data = $operation();
        } catch (LogigateException $error) {
            // Keep the application's exception contract and redact the SDK response.
            // Do not attach the SDK exception: its response may contain credentials.
            $response = new Response(new \GuzzleHttp\Psr7\Response($error->getCode(), [],
                json_encode($error->getResponseBody() ?? [], JSON_THROW_ON_ERROR)));
            return $this->normalize($response);
        }

        return array_key_exists('estado', $data) ? $this->sanitize($data)
            : ['estado' => 'ok', 'data' => $this->sanitize($data)];
    }

    private function request(array $config = [], array $credenciais = [], bool $retry = true): PendingRequest
    {
        $config = $this->resolveConfig($config);
        $credenciais = $this->resolveCredenciais($credenciais);
        $token = $credenciais['api_token'] ?? $credenciais['api_key'] ?? null;

        if (! is_string($token) || trim($token) === '') {
            throw new CredenciaisFacturacaoInvalidasException('Token/API key da integração de facturação não configurado.');
        }

        return Http::acceptJson()
            ->asJson()
            ->withToken($token)
            ->timeout(max(1, (int) ($config['timeout'] ?? 15)))
            ->retry(
                $retry ? max(0, (int) ($config['retry_attempts'] ?? $config['retry'] ?? 1)) : 1,
                max(0, (int) ($config['retry_sleep'] ?? 250)),
                throw: false,
            );
    }

    private function normalize(Response $response): array
    {
        $json = $response->json();
        $data = is_array($json) ? $json : $response->body();

        if ($response->successful()) {
            if (is_array($data) && array_key_exists('estado', $data)) {
                return $this->sanitize($data);
            }

            return [
                'estado' => 'ok',
                'data' => $this->sanitize($data),
            ];
        }

        $error = [
            'estado' => 'erro',
            'texto' => $this->errorMessage($data),
            'codigo_erro' => $response->status(),
            'data' => $this->sanitize($data),
        ];

        if (in_array($response->status(), [401, 403], true)) {
            throw new CredenciaisFacturacaoInvalidasException($error['texto'], $error, $response->status());
        }

        if ($response->status() === 422) {
            throw new FacturacaoIntegracaoException($error['texto'], $error, $response->status());
        }

        throw new FacturaExternaFalhouException($error['texto'], $error, $response->status());
    }

    private function errorMessage(mixed $data): string
    {
        if (is_array($data)) {
            foreach (['texto', 'message', 'error', 'erro'] as $key) {
                if (isset($data[$key]) && is_scalar($data[$key])) {
                    return (string) $data[$key];
                }
            }
        }

        return 'Falha na comunicação com a API de Facturação Hongayetu.';
    }

    private function resolveConfig(array $config): array
    {
        $fallback = $config !== [] ? $config : $this->config;
        $internal = array_filter([
            'api_url' => config('hongayetu_facturacao.api_url', self::DEFAULT_BASE_URL),
            'host_header' => config('hongayetu_facturacao.host_header'),
            'timeout' => config('hongayetu_facturacao.timeout'),
            'retry_attempts' => config('hongayetu_facturacao.retry'),
            'environment' => config('hongayetu_facturacao.environment'),
        ], fn ($value) => $value !== null && $value !== '');

        return array_merge($fallback, $internal);
    }

    private function resolveCredenciais(array $credenciais): array
    {
        $fallback = $credenciais !== [] ? $credenciais : $this->credenciais;
        $internal = array_filter([
            'api_token' => config('hongayetu_facturacao.api_token'),
            'api_key' => config('hongayetu_facturacao.api_key'),
        ], fn ($value) => $value !== null && $value !== '');

        return array_merge($fallback, $internal);
    }

    private function sanitize(mixed $data): mixed
    {
        if (! is_array($data)) {
            return $data;
        }

        foreach ($data as $key => $value) {
            if (in_array((string) $key, ['token', 'api_token', 'api_key', 'secret', 'password'], true)) {
                $data[$key] = '***';

                continue;
            }

            $data[$key] = $this->sanitize($value);
        }

        return $data;
    }
}
