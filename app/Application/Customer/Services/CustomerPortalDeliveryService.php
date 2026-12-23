<?php

namespace App\Application\Customer\Services;

use App\Application\Customer\Queries\BuscarCustomerQuery;
use App\Mail\ClientePortalCredentialsMail;
use App\Models\PortalAccessNotification;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;

class CustomerPortalDeliveryService
{
    public function __construct(private readonly PortalAccessNotificationService $notifications, private readonly PortalAccessLinkService $links) {}

    public function notification(int $customerId, ?string $id, int $empresaId): ?PortalAccessNotification
    {
        abort_unless($empresaId > 0 && TenantContext::empresaId() === $empresaId, 403);
        $customer = app(BuscarCustomerQuery::class)->execute($customerId);
        Gate::authorize('managePortalCredentials', $customer);
        $query = PortalAccessNotification::query()->where('empresa_id', $empresaId)->where('customer_id', $customerId);

        return $id ? $query->whereKey($id)->firstOrFail() : $query->whereNull('consumed_at')->where('status', '!=', 'superseded')->first();
    }

    public function link(PortalAccessNotification $notification): ?string
    {
        if ($notification->consumed_at || $notification->status === 'superseded'
            || ($notification->auth_method !== 'otp' && ! $notification->expires_at->isFuture()) || ! $this->links->portal($notification)) {
            return null;
        }
        try {
            return $this->links->url($notification);
        } catch (\Throwable) {
            return null;
        }
    }

    public function sendWhatsapp(int $customerId, array $credentials, int $empresaId): void
    {
        $row = $this->notification($customerId, $credentials['notification_id'] ?? '', $empresaId);
        if (! $row) {
            throw new \RuntimeException('Não existe um envio associado a esta operação.');
        }
        $this->notifications->retry($row);
    }

    public function sendEmail(int $customerId, array $credentials, int $empresaId): void
    {
        $row = $this->notification($customerId, $credentials['notification_id'] ?? '', $empresaId);
        if (! $row || ! ($url = $this->link($row))) {
            throw new \RuntimeException('O link já não está disponível.');
        }
        $portal = $this->links->portal($row);
        $email = trim((string) $portal->customer?->Email);
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('O importador não tem um email válido.');
        }
        $key = 'portal-link-email:'.hash('sha256', $row->id.'|'.$row->expires_at->getTimestamp().'|'.$email);
        Cache::lock($key.':lock', 90)->block(2, function () use ($key, $portal, $email, $url, $row): void {
            if (Cache::has($key)) {
                return;
            }
            if (in_array(config('mail.mailers.'.config('mail.default').'.transport'), ['log', 'array', 'failover', 'roundrobin'], true)) {
                throw new \RuntimeException('Configure um transporte de email efectivo, como SMTP.');
            }
            try {
                $sent = Mail::to($email)->send(new ClientePortalCredentialsMail(
                    (string) $portal->empresas?->Empresa, $portal->username, $url, $row->auth_method === 'otp',
                ));
                if ($sent === null && ! Mail::isFake()) {
                    throw new \RuntimeException('Envio não confirmado.');
                }
            } catch (\Throwable) {
                throw new \RuntimeException('Não foi possível confirmar o envio do email.');
            }
            Cache::put($key, true, now()->addMinutes(30));
        });
    }
}
