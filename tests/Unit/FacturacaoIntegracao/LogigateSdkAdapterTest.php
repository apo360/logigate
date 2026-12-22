<?php

namespace Tests\Unit\FacturacaoIntegracao;

use App\Domains\FacturacaoIntegracao\Exceptions\CredenciaisFacturacaoInvalidasException;
use App\Domains\FacturacaoIntegracao\Exceptions\FacturacaoIntegracaoException;
use App\Domains\FacturacaoIntegracao\Exceptions\FacturaExternaFalhouException;
use App\Infrastructure\FacturacaoIntegracao\Hongayetu\HttpHongayetuFacturacaoClient;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LogigateSdkAdapterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['hongayetu_facturacao.api_url' => 'https://sdk.test/logigate/v1',
            'hongayetu_facturacao.api_token' => null, 'hongayetu_facturacao.api_key' => null,
            'hongayetu_facturacao.retry' => 1, 'hongayetu_facturacao.host_header' => null]);
        Http::preventStrayRequests();
    }

    public function test_sdk_keeps_company_tokens_separate_and_preserves_query_and_host(): void
    {
        config(['hongayetu_facturacao.host_header' => 'api.hongayetu.com']);
        Http::fake(['*' => Http::response(['estado' => 'ok', 'data' => []])]);
        $client = new HttpHongayetuFacturacaoClient;
        $client->listarClientes(['page' => 2], [], ['api_token' => 'company-one']);
        $client->listarEstabelecimentos([], [], ['api_token' => 'company-two']);
        $this->assertSame('api.hongayetu.com', Http::recorded()[0][0]->header('Host')[0]);
        Http::assertSent(fn ($request) => $request->url() === 'https://sdk.test/logigate/v1/facturacao/clientes?page=2'
            && $request->hasHeader('Authorization', 'Bearer company-one') && $request->hasHeader('Host', 'api.hongayetu.com'));
        Http::assertSent(fn ($request) => $request->url() === 'https://sdk.test/logigate/v1/geral/estabelecimentos'
            && $request->hasHeader('Authorization', 'Bearer company-two'));
    }

    public function test_sdk_requests_base64_pdf_using_the_documented_format_parameter(): void
    {
        Http::fake(['*' => Http::response(['estado' => 'ok', 'data' => ['pdf_base64' => base64_encode('%PDF-example')]])]);
        $result = (new HttpHongayetuFacturacaoClient)->obterPdfFactura(42, true, [], ['api_token' => 'company-token']);
        $this->assertSame(base64_encode('%PDF-example'), $result['data']['pdf_base64']);
        Http::assertSent(fn ($request) => $request->url() === 'https://sdk.test/logigate/v1/facturacao/facturas/42/pdf?formato=base64');
    }

    public function test_binary_pdf_keeps_bytes_and_authenticated_request(): void
    {
        $bytes = "%PDF-1.4\n\0example\n%%EOF";
        Http::fake(['*' => Http::response($bytes, 200, ['Content-Type' => 'application/pdf'])]);
        $result = (new HttpHongayetuFacturacaoClient)->obterPdfFactura(42, false, [], ['api_token' => 'company-token']);
        $this->assertSame($bytes, $result);
        Http::assertSent(fn ($request) => $request->url() === 'https://sdk.test/logigate/v1/facturacao/facturas/42/pdf'
            && $request->hasHeader('Authorization', 'Bearer company-token'));
    }

    public function test_invoice_retry_reuses_the_idempotency_header_and_original_payload(): void
    {
        config(['hongayetu_facturacao.retry' => 2]);
        Http::fake(['*' => Http::sequence()->push(['texto' => 'Indisponível'], 503)->push(['estado' => 'ok', 'data' => ['id' => 42]], 201)]);
        $result = (new HttpHongayetuFacturacaoClient)->emitirFactura(['idempotency_key' => 'invoice-unique', 'cliente_id' => 7], [], ['api_token' => 'company-token']);
        $this->assertSame(42, $result['data']['id']);
        Http::assertSentCount(2);
        foreach (Http::recorded() as [$request]) {
            $this->assertTrue($request->hasHeader('Idempotency-Key', 'invoice-unique'));
            $this->assertSame(7, $request['cliente_id']);
            $this->assertArrayNotHasKey('idempotency_key', $request->data());
        }
    }

    #[DataProvider('errors')]
    public function test_sdk_errors_keep_domain_exception_status_message_and_redaction(int $status, string $exception): void
    {
        Http::fake(['*' => Http::response(['estado' => 'erro', 'texto' => 'Mensagem da central',
            'codigo_erro' => 'ERROR_CODE', 'data' => ['api_token' => 'never-expose']], $status)]);
        try {
            (new HttpHongayetuFacturacaoClient)->listarFacturas([], [], ['api_token' => 'company-token']);
            $this->fail('A resposta deveria lançar uma excepção.');
        } catch (FacturacaoIntegracaoException $error) {
            $this->assertSame($exception, $error::class);
            $this->assertSame($status, $error->getCode());
            $this->assertSame('Mensagem da central', $error->getMessage());
            $this->assertSame('***', $error->context()['data']['data']['api_token']);
            $this->assertNull($error->getPrevious());
        }
    }

    public static function errors(): array
    {
        return [[401, CredenciaisFacturacaoInvalidasException::class], [403, CredenciaisFacturacaoInvalidasException::class],
            [422, FacturacaoIntegracaoException::class], [429, FacturaExternaFalhouException::class], [503, FacturaExternaFalhouException::class]];
    }

    public function test_binary_pdf_failure_keeps_domain_error_contract(): void
    {
        Http::fake(['*' => Http::response(['texto' => 'Token revogado'], 401)]);
        $this->expectException(CredenciaisFacturacaoInvalidasException::class);
        $this->expectExceptionMessage('Token revogado');
        (new HttpHongayetuFacturacaoClient)->obterPdfFactura(42, false, [], ['api_token' => 'company-token']);
    }
}
