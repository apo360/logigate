<?php

namespace App\Application\Customer\Services;

use App\Application\Customer\DTOs\CredenciaisClientePortalDTO;
use App\Domains\ClientePortal\Actions\GerarCredenciaisClienteAction;
use App\Domains\ClientePortal\Actions\RedefinirPasswordClienteAction;
use App\Domains\ClientePortal\DTOs\CredenciaisClienteDTO;
use App\Models\ClientePortal;
use App\Models\Customer;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CustomerPortalCredentialService
{
    public function hasCredentials(Customer $customer): bool
    {
        return ClientePortal::query()->where('customer_id', $customer->id)
            ->where('empresa_id', TenantContext::empresaId())->exists();
    }

    public function create(Customer $customer): CredenciaisClientePortalDTO
    {
        return DB::transaction(function () use ($customer): CredenciaisClientePortalDTO {
            Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $username = $this->generateUsername($customer);
            if (ClientePortal::query()->where('username', $username)->exists()) {
                $username .= '-'.TenantContext::empresaId().'-'.$customer->id;
            }
            $password = Str::password(40);

            app(GerarCredenciaisClienteAction::class)->execute(
                $customer->id,
                new CredenciaisClienteDTO(
                    username: $username,
                    email: $customer->Email,
                    password: $password,
                )
            );

            $portal = ClientePortal::query()->where('customer_id', $customer->id)->where('empresa_id', TenantContext::empresaId())->firstOrFail();
            $notification = app(PortalAccessNotificationService::class)->record($portal, 'create');

            return new CredenciaisClientePortalDTO(
                customerId: $customer->id,
                username: $username,
                password: null,
                created: true,
                message: 'Credenciais criadas. O importador receberá um código WhatsApp para validar o acesso e definir a senha.',
                notificationId: $notification->id,
            );
        });
    }

    public function reset(Customer $customer): CredenciaisClientePortalDTO
    {
        return DB::transaction(function () use ($customer): CredenciaisClientePortalDTO {
            $portal = ClientePortal::query()->where('customer_id', $customer->id)->where('empresa_id', TenantContext::empresaId())
                ->lockForUpdate()->firstOrFail();
            $password = Str::password(40);

            app(RedefinirPasswordClienteAction::class)->execute($customer->id, $password);

            $portal->refresh();
            $notification = app(PortalAccessNotificationService::class)->record($portal, 'reset');

            return new CredenciaisClientePortalDTO(
                customerId: $customer->id,
                username: $portal?->username ?? $this->generateUsername($customer),
                password: null,
                created: false,
                message: 'Credenciais redefinidas. O importador receberá um novo código WhatsApp para definir a senha.',
                notificationId: $notification->id,
            );
        });
    }

    private function generateUsername(Customer $customer): string
    {
        return strtolower(
            preg_replace('/[^a-zA-Z0-9]/', '', $customer->CustomerTaxID ?: 'cliente'.$customer->id)
        );
    }
}
