<?php

namespace App\Infrastructure\Honga;

use Illuminate\Support\Facades\Http;

class HongaProjectClient
{
    public function send(string $scope, string $method, string $path, array $data = [], array $extraHeaders = []): array
    {
        $url = config("honga.{$scope}_url");
        if (! $url) {
            throw new \RuntimeException('O endereço da central não está configurado.');
        }
        $headers = config("honga.{$scope}_host") ? ['Host' => config("honga.{$scope}_host")] : [];
        $request = Http::acceptJson()->asJson()->withHeaders(array_merge($headers, $extraHeaders))->connectTimeout(3)->timeout(config('honga.timeout'));
        if ($token = config("honga.{$scope}_token")) {
            $request = $request->withToken($token);
        } else {
            $request = $request->withHeaders([
                'X-Client-Id' => config('honga.client_id'), 'X-Client-Secret' => config('honga.client_secret'),
            ]);
        }
        $response = $request->send($method, rtrim($url, '/').'/'.ltrim($path, '/'), [strtoupper($method) === 'GET' ? 'query' : 'json' => $data]);
        if (! $response->successful() || ! is_array($response->json())) {
            throw new HongaRequestException($response->status(), is_array($response->json()) ? $response->json() : []);
        }

        return $response->json();
    }
}
