<?php

namespace App\Application\Customer\Services;

use App\Models\ClientePortal;
use App\Models\PortalAccessNotification;
use Illuminate\Support\Facades\DB;

class PortalAccessLinkService
{
    public function version(ClientePortal $portal): string
    {
        return hash_hmac('sha256', $portal->getRawOriginal('password'), $this->signingKey());
    }

    public function token(PortalAccessNotification $notification): string
    {
        // Reproducible by the worker without storing a bearer token or putting it in a job.
        return hash_hmac('sha256', 'portal-access|'.$notification->id.'|'.$notification->expires_at->getTimestamp(), $this->signingKey());
    }

    private function signingKey(): string
    {
        $key = (string) config('app.key');
        if (strlen($key) < 32) {
            throw new \RuntimeException('A chave da aplicação não está configurada.');
        }

        return $key;
    }

    public function url(PortalAccessNotification $notification): string
    {
        // Never derive the message destination from the HTTP Host header.
        $base = rtrim((string) (config('portal-access.public_url') ?: config('app.url')), '/');
        $parts = parse_url($base);
        $path = $notification->auth_method === 'otp'
            ? route('cliente.portal.otp', absolute: false)
            : route('cliente.portal.password.setup', ['notification' => $notification->id], absolute: false);
        $basePath = rtrim($parts['path'] ?? '', '/');
        if ($basePath !== '' && str_starts_with($path, $basePath.'/')) {
            $path = substr($path, strlen($basePath));
        }
        $url = $base.'/'.ltrim($path, '/');
        if (($parts['scheme'] ?? '') !== 'https' && ! in_array($parts['host'] ?? '', ['127.0.0.1', 'localhost', '[::1]'], true)) {
            throw new \RuntimeException('Configure APP_URL com HTTPS para o link do portal.');
        }
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new \RuntimeException('Configure APP_URL sem credenciais nem parâmetros.');
        }

        // A fragment never reaches server access logs or Referer headers.
        return $notification->auth_method === 'otp' ? $url : $url.'#token='.$this->token($notification);
    }

    public function portal(PortalAccessNotification $notification): ?ClientePortal
    {
        $portal = ClientePortal::query()->whereKey($notification->cliente_portal_id)
            ->where('empresa_id', $notification->empresa_id)->where('customer_id', $notification->customer_id)
            ->where('is_active', true)->first();

        return $portal && $portal->customer && $portal->empresas && hash_equals($notification->credential_version, $this->version($portal)) ? $portal : null;
    }

    public function valid(PortalAccessNotification $notification, string $token): bool
    {
        return $notification->auth_method !== 'otp' && $notification->status !== 'superseded' && ! $notification->consumed_at && $notification->expires_at->isFuture()
            && preg_match('/^[a-f0-9]{64}$/', $token)
            && hash_equals($notification->token_hash, hash('sha256', $token)) && $this->portal($notification) !== null;
    }

    public function consume(string $id, string $token, #[\SensitiveParameter] string $password): bool
    {
        return DB::transaction(function () use ($id, $token, $password): bool {
            $notification = PortalAccessNotification::query()->whereKey($id)->first();
            if (! $notification) {
                return false;
            }
            // Generation/reset use the same portal lock. Concurrent consumers can only win once.
            $portal = ClientePortal::query()->whereKey($notification->cliente_portal_id)->lockForUpdate()->first();
            $notification = PortalAccessNotification::query()->whereKey($id)->lockForUpdate()->first();
            if (! $portal || ! $this->valid($notification, $token)) {
                return false;
            }
            $portal->forceFill(['password' => $password, 'password_reset_at' => now()])->save();
            $notification->forceFill(['consumed_at' => now()])->save();
            PortalAccessNotification::query()->where('cliente_portal_id', $portal->id)->where('id', '!=', $id)
                ->whereNull('consumed_at')->update(['status' => 'superseded']);

            return true;
        });
    }
}
