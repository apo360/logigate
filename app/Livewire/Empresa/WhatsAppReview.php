<?php

namespace App\Livewire\Empresa;

use App\Application\Customer\Exceptions\PortalWhatsAppException;
use App\Application\Integracoes\Services\MetaWhatsAppManagementService;
use App\Models\Empresa;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

class WhatsAppReview extends Component
{
    #[Locked]
    public int $empresaId;

    #[Locked]
    public string $attemptId;

    #[Locked]
    public array $templates = [];

    #[Locked]
    public ?array $created = null;

    #[Locked]
    public ?array $sender = null;

    #[Locked]
    public ?string $messageId = null;

    #[Locked]
    public string $feedback = '';

    #[Locked]
    public bool $sendAttempted = false;

    #[Locked]
    public bool $more = false;

    public string $name = 'portal_verification_code_v2';

    public string $language = 'pt_PT';

    public string $filter = '';

    public string $recipient = '';

    public bool $verifiedRecipient = false;

    public function mount(): void
    {
        $this->empresaId = (int) TenantContext::empresaId();
        $this->authorizeCompany();
        $this->attemptId = (string) Str::uuid();
    }

    private function authorizeCompany(): Empresa
    {
        abort_unless($this->empresaId && TenantContext::empresaId() === $this->empresaId, 403);
        $empresa = Empresa::findOrFail($this->empresaId);
        Gate::authorize('manageIntegrations', $empresa);

        return $empresa;
    }

    public function listTemplates(MetaWhatsAppManagementService $meta): void
    {
        $empresa = $this->authorizeCompany();
        $this->validate(['filter' => ['nullable', 'regex:/^[a-z0-9_]{1,512}$/']]);
        $this->perform(function () use ($meta, $empresa) {
            $result = $meta->templates(auth()->user(), $empresa, $this->filter ?: null);
            $this->templates = $result['data'];
            $this->more = $result['more'];

            return 'Consulta GET de modelos concluída na Meta.';
        });
    }

    public function createTemplate(MetaWhatsAppManagementService $meta): void
    {
        $empresa = $this->authorizeCompany();
        $this->validate(['name' => ['required', 'regex:/^[a-z0-9_]{1,512}$/'], 'language' => ['required', 'in:pt_PT,pt_BR']]);
        $this->perform(function () use ($meta, $empresa) {
            // A repeated click for the same name cannot issue another POST during this session.
            $key = 'whatsapp-template:'.$this->empresaId.':'.$this->attemptId.':'.hash('sha256', $this->name.'|'.$this->language);
            if (! Cache::add($key, true, now()->addHour())) {
                return 'Criação já solicitada para este nome e idioma. Use Consultar modelos para confirmar antes de repetir.';
            }
            $this->created = $meta->createTemplate(auth()->user(), $empresa, $this->name, $this->language);
            $this->filter = $this->name;

            return 'Modelo criado na Meta. Estado real: '.$this->created['status'].'. Use Consultar modelos para confirmar por GET.';
        });
    }

    public function inspectSender(MetaWhatsAppManagementService $meta): void
    {
        $empresa = $this->authorizeCompany();
        $this->sender = null;
        $this->perform(function () use ($meta, $empresa) {
            $this->sender = $meta->inspectSender(auth()->user(), $empresa);

            return 'Remetente encontrado na WABA. As aplicações apresentadas estão subscritas aos webhooks; isto não comprova a propriedade do token.';
        });
    }

    public function validatePortalTemplate(MetaWhatsAppManagementService $meta): void
    {
        $empresa = $this->authorizeCompany();
        $this->perform(function () use ($meta, $empresa) {
            $template = $meta->validatePortalTemplate(auth()->user(), $empresa);

            return 'Modelo '.$template['name'].' / '.$template['language'].' APPROVED; AUTHENTICATION com código OTP e botão Copiar código.';
        });
    }

    public function sendChannelTest(MetaWhatsAppManagementService $meta): void
    {
        $empresa = $this->authorizeCompany();
        $this->validate(['recipient' => ['required', 'string', 'max:30'], 'verifiedRecipient' => ['accepted']]);
        if ($this->sendAttempted || ! Cache::add('whatsapp-review-send:'.$this->empresaId.':'.$this->attemptId, true, now()->addHour())) {
            $this->feedback = 'Este ensaio já foi solicitado. Confirme a recepção antes de iniciar outro ensaio.';

            return;
        }
        $this->sendAttempted = true;
        $this->perform(function () use ($meta, $empresa) {
            $this->messageId = $meta->sendChannelTest(auth()->user(), $empresa, $this->recipient);
            $this->recipient = '';
            $this->verifiedRecipient = false;

            return 'Teste do canal aceite pela Meta. A entrega deve ser confirmada no WhatsApp do destinatário. Este teste não gera acesso ao portal.';
        });
    }

    private function perform(callable $operation): void
    {
        try {
            $this->feedback = $operation();
        } catch (ModelNotFoundException) {
            $this->feedback = 'Configure a ligação Meta WhatsApp desta empresa antes de continuar.';
        } catch (PortalWhatsAppException) {
            $this->feedback = 'Envio sem confirmação. Verifique a ligação activa e a recepção no WhatsApp antes de repetir.';
        } catch (\RuntimeException $exception) {
            $this->feedback = $exception->getMessage();
        }
    }

    public function render()
    {
        $this->authorizeCompany();

        return view('livewire.empresa.whats-app-review', ['bodyExample' => MetaWhatsAppManagementService::AUTHENTICATION_PREVIEW]);
    }
}
