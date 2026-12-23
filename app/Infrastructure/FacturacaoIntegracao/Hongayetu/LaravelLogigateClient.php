<?php

namespace App\Infrastructure\FacturacaoIntegracao\Hongayetu;

use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Create;
use HongaYetu\LogigateSDK\LogigateClient;
use Illuminate\Http\Client\PendingRequest;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/** Keep Laravel HTTP instrumentation, fakes and retry policy behind the SDK resources. */
class LaravelLogigateClient extends LogigateClient
{
    public function __construct(string $token, string $baseUrl, int $timeout, PendingRequest $transport, array $headers = [])
    {
        parent::__construct($token, $baseUrl, $timeout);
        $defaults = $this->http->getConfig();
        $handler = HandlerStack::create(function (RequestInterface $request) use ($transport, $headers) {
            $requestHeaders = array_replace($request->getHeaders(), $headers);
            $response = $transport->replaceHeaders($requestHeaders)
                ->withBody((string) $request->getBody(), $request->getHeaderLine('Content-Type') ?: 'application/json')
                ->send($request->getMethod(), (string) $request->getUri());

            return Create::promiseFor($response->toPsrResponse());
        });
        $this->http = new Client(array_replace($defaults, [
            'handler' => $handler,
            'headers' => array_merge($defaults['headers'], $headers),
        ]));
    }

    public function pdfBinario(int $id): ResponseInterface
    {
        return $this->http->get("facturacao/facturas/{$id}/pdf");
    }
}
