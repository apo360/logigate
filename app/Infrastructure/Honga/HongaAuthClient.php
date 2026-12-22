<?php

namespace App\Infrastructure\Honga;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/** Transport for the OAuth/auth contracts documented in the central's CONTRATOS.md. */
class HongaAuthClient
{
    public function authorizationUrl(string $state, string $verifier): string
    {
        $this->ensureConfigured();

        return rtrim(config('honga.url'), '/').'/oauth/authorize?'.http_build_query([
            'response_type' => 'code', 'client_id' => config('honga.client_id'),
            'redirect_uri' => route('honga.callback'), 'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]);
    }

    public function exchange(string $code, string $verifier): array
    {
        $response = $this->request()->asForm()->post(rtrim(config('honga.url'), '/').'/oauth/token', [
            'grant_type' => 'authorization_code', 'code' => $code,
            'client_id' => config('honga.client_id'), 'client_secret' => config('honga.client_secret'),
            'redirect_uri' => route('honga.callback'), 'code_verifier' => $verifier,
        ]);
        if (! $response->successful()) {
            $text = $response->json('texto') ?? $response->json('error_description');
            throw ValidationException::withMessages(['honga' => is_string($text) ? $text : 'Não foi possível concluir a entrada. Tenta novamente.']);
        }
        $data = $response->json();
        if (! is_array($data) || ! is_string($data['access_token'] ?? null)
            || $data['access_token'] === '' || ! is_array($data['user'] ?? null)
            || ! is_numeric($data['expires_in'] ?? null) || $data['expires_in'] <= 0) {
            throw ValidationException::withMessages(['honga' => 'Resposta de autenticação inválida.']);
        }

        return $data;
    }

    public function registerSession(string $token, string $centralId, string $localId): void
    {
        $response = $this->request()->withToken($token)->post(rtrim(config('honga.url'), '/').'/api/v1/auth/sessions', [
            'honga_session_id' => $centralId, 'client_session_id' => $localId,
        ]);
        if (! $response->successful()) {
            throw ValidationException::withMessages(['honga' => 'Não foi possível registar a sessão na Honga Yetu.']);
        }
    }

    public function revoke(string $token): void
    {
        $this->request()->withToken($token)->post(rtrim(config('honga.url'), '/').'/api/v1/auth/revoke');
    }

    private function request(): PendingRequest
    {
        $this->ensureConfigured();
        $headers = config('honga.host_header') ? ['Host' => config('honga.host_header')] : [];

        return Http::acceptJson()->withHeaders($headers)->connectTimeout(3)->timeout(config('honga.timeout'));
    }

    private function ensureConfigured(): void
    {
        abort_unless(config('honga.url') && config('honga.client_id') && config('honga.client_secret'),
            503, 'A entrada Honga Yetu ainda não está configurada.');
    }
}
