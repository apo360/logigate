<?php

namespace App\Application\Customer\Services;

use App\Models\ClientePortal;
use App\Models\PortalAccessNotification;
use Illuminate\Support\Facades\DB;

class PortalAccessOtpService
{
    public const MAX_FAILURES = 5;

    public function __construct(private readonly PortalAccessLinkService $links) {}

    private function key(): string
    {
        $key = (string) config('app.key');
        if (strlen($key) < 32) {
            throw new \RuntimeException('A chave da aplicação não está configurada.');
        }

        return $key;
    }

    public function code(PortalAccessNotification $row): string
    {
        // Domain-separated PRF: workers can reproduce the code without storing or queueing it.
        $digest = hash_hmac('sha256', 'portal-otp|'.$row->id.'|'.$row->empresa_id.'|'.$row->credential_version.'|'.$row->otp_generation.'|'.$row->expires_at->getTimestamp(), $this->key());

        return str_pad((string) (hexdec(substr($digest, 0, 12)) % 100000000), 8, '0', STR_PAD_LEFT);
    }

    public function issue(PortalAccessNotification $row): void
    {
        $row->auth_method = 'otp';
        $row->otp_generation = (int) $row->otp_generation + 1;
        $row->otp_failures = 0;
        $row->otp_verified_at = null;
        $row->setup_grant_hash = null;
        $row->setup_grant_expires_at = null;
        $row->expires_at = now()->addMinutes(max(1, min(90, (int) config('portal-access.otp_expire_minutes', 10))))->startOfSecond();
        $row->otp_hash = $this->digest($this->code($row));
    }

    private function digest(#[\SensitiveParameter] string $code): string
    {
        // A database dump must not permit enumerating the eight-digit space offline.
        return hash_hmac('sha256', 'portal-otp-verification|'.$code, $this->key());
    }

    public function verify(string $username, #[\SensitiveParameter] string $code): ?array
    {
        return DB::transaction(function () use ($username, $code): ?array {
            // The username is globally unique. Do not use the administrator's tenant session here.
            $portal = ClientePortal::query()->where('username', $username)->where('is_active', true)->lockForUpdate()->first();
            if (! $portal) {
                return null;
            }
            $row = PortalAccessNotification::query()->where('cliente_portal_id', $portal->id)
                ->where('empresa_id', $portal->empresa_id)->where('customer_id', $portal->customer_id)
                ->where('auth_method', 'otp')->where('status', '!=', 'superseded')->whereNull('consumed_at')
                ->latest('created_at')->lockForUpdate()->first();
            if (! $row || $row->otp_verified_at || ! $row->expires_at->isFuture()
                || $row->otp_failures >= self::MAX_FAILURES || ! $this->links->portal($row)) {
                return null;
            }
            if (! preg_match('/^\d{8}$/D', $code) || ! hash_equals((string) $row->otp_hash, $this->digest($code))) {
                $row->increment('otp_failures');

                return null;
            }
            $grant = bin2hex(random_bytes(32));
            // Consume the OTP now. Only this browser's short-lived grant can set the password.
            $row->forceFill(['otp_verified_at' => now(), 'setup_grant_hash' => hash('sha256', $grant),
                'setup_grant_expires_at' => now()->addMinutes(10)])->save();

            return ['id' => $row->id, 'token' => $grant];
        });
    }

    public function granted(#[\SensitiveParameter] ?array $grant): ?PortalAccessNotification
    {
        if (! is_string($grant['id'] ?? null) || ! is_string($grant['token'] ?? null)) {
            return null;
        }
        $row = PortalAccessNotification::query()->find($grant['id']);

        return $row && $this->matchesGrant($row, $grant['token']) && $this->links->portal($row) ? $row : null;
    }

    private function matchesGrant(PortalAccessNotification $row, #[\SensitiveParameter] string $token): bool
    {
        return $row->auth_method === 'otp' && $row->otp_verified_at !== null && ! $row->consumed_at
            && $row->status !== 'superseded' && (bool) $row->setup_grant_expires_at?->isFuture()
            && hash_equals((string) $row->setup_grant_hash, hash('sha256', $token));
    }

    public function consume(#[\SensitiveParameter] array $grant, #[\SensitiveParameter] string $password): bool
    {
        return DB::transaction(function () use ($grant, $password): bool {
            $row = $this->granted($grant);
            if (! $row) {
                return false;
            }
            // Same lock order as generation, reset and OTP verification.
            $portal = ClientePortal::query()->whereKey($row->cliente_portal_id)->lockForUpdate()->first();
            $row = PortalAccessNotification::query()->whereKey($row->id)->lockForUpdate()->first();
            // Validate the locking reads themselves: a repeatable-read snapshot can
            // otherwise still show an authorization consumed while we waited for the lock.
            if (! $portal || ! $row || ! $this->matchesGrant($row, $grant['token']) || ! $portal->is_active
                || (int) $portal->empresa_id !== (int) $row->empresa_id || (int) $portal->customer_id !== (int) $row->customer_id
                || ! hash_equals($row->credential_version, $this->links->version($portal)) || ! $portal->customer || ! $portal->empresas) {
                return false;
            }
            $portal->forceFill(['password' => $password, 'password_reset_at' => now()])->save();
            $row->forceFill(['consumed_at' => now(), 'setup_grant_hash' => null])->save();
            PortalAccessNotification::query()->where('cliente_portal_id', $portal->id)->where('id', '!=', $row->id)
                ->whereNull('consumed_at')->update(['status' => 'superseded']);

            return true;
        });
    }
}
