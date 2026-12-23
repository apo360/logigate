<?php

namespace App\Livewire\Customers;

use App\Application\Customer\Actions\CriarCredenciaisClientePortalAction;
use App\Application\Customer\Actions\RedefinirCredenciaisClientePortalAction;
use App\Application\Customer\Queries\BuscarCustomerQuery;
use App\Application\Customer\Services\CustomerPortalDeliveryService;
use App\Application\Customer\Services\PortalAccessLinkService;
use App\Application\Customer\Services\PortalAccessOtpService;
use App\Application\Customer\Services\PortalWhatsAppService;
use App\Models\Customer;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class PortalCredenciaModal extends Component
{
    public bool $open = false;

    #[Locked]
    public ?int $customerId = null;

    public ?Customer $customer = null;

    #[Locked]
    public ?array $credentials = null;

    #[Locked]
    public ?int $credentialsEmpresaId = null;

    #[Locked]
    public bool $emailSent = false;

    #[Locked]
    public bool $whatsappSent = false;

    #[Locked]
    public string $deliveryMessage = '';

    public function mount(?int $customerId = null): void
    {
        $this->customerId = $customerId;
        if ($customerId) {
            $this->loadCustomer($customerId);
        }
    }

    #[On('open-customer-portal-credentials-modal')]
    public function openModal(int $customerId): void
    {
        $this->closeModal();
        $this->customerId = $customerId;
        $this->loadCustomer($customerId);
        Gate::authorize('managePortalCredentials', $this->customer);
        $this->open = true;
        $this->refreshDelivery();
    }

    public function closeModal(): void
    {
        $this->open = false;
        $this->credentials = null;
        $this->credentialsEmpresaId = null;
        $this->emailSent = $this->whatsappSent = false;
        $this->deliveryMessage = '';
    }

    public function createCredentials(CriarCredenciaisClientePortalAction $action): void
    {
        $this->completeOperation(fn () => $action->execute($this->customerId));
    }

    public function resetCredentials(RedefinirCredenciaisClientePortalAction $action): void
    {
        $this->completeOperation(fn () => $action->execute($this->customerId));
    }

    private function completeOperation(callable $operation): void
    {
        $this->authorizeCustomer();
        try {
            $dto = $operation();
            $this->credentials = $dto->toArray();
            $this->credentialsEmpresaId = TenantContext::empresaId();
            $this->emailSent = false;
            $this->refreshDelivery();
            $this->dispatch('toast', type: 'success', message: $dto->message);
        } catch (\Throwable) {
            // Never log exception arguments from a credential operation.
            $this->feedback('error', 'Não foi possível concluir a operação. Verifique se o importador já tem credenciais e se possui autorização.');
        }
    }

    public function sendEmail(CustomerPortalDeliveryService $delivery): void
    {
        if (! $this->authorizeSending()) {
            return;
        }
        try {
            $delivery->sendEmail($this->customerId, $this->credentials, $this->credentialsEmpresaId);
            $this->emailSent = true;
            $this->feedback('success', 'Email com as instruções de acesso aceite pelo servidor. O código é enviado separadamente por WhatsApp.');
        } catch (\Throwable) {
            $this->feedback('error', 'Não foi possível enviar o email. Verifique o endereço, o transporte e a validade do link.');
        }
    }

    public function sendWhatsapp(CustomerPortalDeliveryService $delivery): void
    {
        if (! $this->authorizeSending()) {
            return;
        }
        try {
            $delivery->sendWhatsapp($this->customerId, $this->credentials, $this->credentialsEmpresaId);
            $this->refreshDelivery();
        } catch (\Throwable) {
            $this->feedback('error', 'Não foi possível repetir o envio. As credenciais gravadas foram preservadas.');
        }
    }

    public function refreshDelivery(): void
    {
        if (! $this->open) {
            return;
        }
        $this->authorizeCustomer();
        $empresaId = TenantContext::empresaId();
        abort_unless($empresaId && (! $this->credentialsEmpresaId || $this->credentialsEmpresaId === $empresaId), 403);
        $row = app(CustomerPortalDeliveryService::class)->notification($this->customerId, $this->credentials['notification_id'] ?? null, $empresaId);
        if ($row) {
            $portal = app(PortalAccessLinkService::class)->portal($row);
            $this->credentials = ['customer_id' => $this->customerId, 'username' => $portal?->username, 'notification_id' => $row->id];
            $this->credentialsEmpresaId = $empresaId;
            $this->whatsappSent = $row->status === 'accepted';
        }
    }

    private function authorizeCustomer(): void
    {
        abort_unless($this->customerId, 403);
        $this->loadCustomer($this->customerId);
        Gate::authorize('managePortalCredentials', $this->customer);
    }

    private function authorizeSending(): bool
    {
        $this->authorizeCustomer();
        if (! $this->credentials || ! $this->credentialsEmpresaId) {
            $this->feedback('error', 'Não existe uma comunicação associada a esta operação.');

            return false;
        }
        abort_unless(TenantContext::empresaId() === $this->credentialsEmpresaId, 403);

        return true;
    }

    private function feedback(string $type, string $message): void
    {
        $this->deliveryMessage = $message;
        $this->dispatch('toast', type: $type, message: $message);
    }

    private function loadCustomer(int $customerId): void
    {
        $this->customer = app(BuscarCustomerQuery::class)->execute($customerId);
    }

    public function render()
    {
        $row = $this->open && $this->credentialsEmpresaId && $this->credentials
            ? app(CustomerPortalDeliveryService::class)->notification($this->customerId, $this->credentials['notification_id'], $this->credentialsEmpresaId) : null;
        $activationUrl = $row ? app(CustomerPortalDeliveryService::class)->link($row) : null;
        $hasCredentials = filled($this->credentials['username'] ?? null) && $activationUrl !== null;
        $emailAvailable = filter_var(trim((string) $this->customer?->Email), FILTER_VALIDATE_EMAIL) !== false;
        $phoneAvailable = PortalWhatsAppService::phone($this->customer?->Telephone) !== null;
        $usesOtp = $row?->auth_method === 'otp';
        $credentialsText = $hasCredentials ? "Portal do Cliente LogiGate\nUtilizador: ".$this->credentials['username']."\nDefinir senha: ".$activationUrl.($usesOtp ? "\nValide o código recebido por WhatsApp para definir a senha." : '') : '';
        $whatsappStatusMessage = $row?->message();
        $whatsappMessageId = $row?->provider_message_id;
        $renewOtp = $usesOtp && (! $row->expires_at->isFuture() || $row->otp_failures >= PortalAccessOtpService::MAX_FAILURES
            || ($row->otp_verified_at && ! $row->setup_grant_expires_at?->isFuture()));
        $canRetryWhatsapp = $row && ! $row->consumed_at && (! $row->otp_verified_at || ! $row->setup_grant_expires_at?->isFuture())
            && (in_array($row->status, ['failed', 'missing_number'], true)
                || ($row->status === 'accepted' && ($renewOtp || $row->whatsapp_delivery_status === 'failed'))
                || ($row->status === 'cancelled' && $renewOtp));
        $pollDelivery = $row && (in_array($row->status, ['queued', 'sending'], true)
            || ($row->status === 'accepted' && ! in_array($row->whatsapp_delivery_status, ['failed', 'delivered', 'read'], true)
                && $row->accepted_at?->isAfter(now()->subMinutes(10))));
        $deliveryFailed = $row && (in_array($row->status, ['failed', 'missing_number', 'unknown'], true) || $row->whatsapp_delivery_status === 'failed');

        return view('livewire.customers.portal-credencia-modal', compact('hasCredentials', 'emailAvailable', 'phoneAvailable', 'credentialsText',
            'activationUrl', 'whatsappStatusMessage', 'whatsappMessageId', 'canRetryWhatsapp', 'pollDelivery', 'deliveryFailed', 'usesOtp'));
    }
}
