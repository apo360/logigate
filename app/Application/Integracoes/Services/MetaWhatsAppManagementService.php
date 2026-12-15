<?php

namespace App\Application\Integracoes\Services;

use App\Application\Customer\Services\PortalWhatsAppService;
use App\Models\Empresa;
use App\Models\EmpresaIntegracao;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class MetaWhatsAppManagementService
{
    public const TEMPLATE_CATEGORY = 'AUTHENTICATION';

    // Illustrative only: Meta supplies the localized authentication text.
    public const AUTHENTICATION_PREVIEW = '{{1}} é o seu código de verificação. Para sua segurança, não partilhe este código.';

    // Legacy link template, retained only for validation of the existing portal flow.
    public const BODY = 'O acesso ao portal de {{1}} foi solicitado. Utilizador: {{2}}. Para definir a sua senha, abra o link temporário de uso único: {{3}}. Se não solicitou este acesso, ignore esta mensagem.';

    public function integration(User $actor, Empresa $empresa): EmpresaIntegracao
    {
        Gate::forUser($actor)->authorize('manageIntegrations', $empresa);

        return EmpresaIntegracao::query()->where('empresa_id', $empresa->id)
            ->where('tipo', 'whatsapp')->where('provedor', 'meta_whatsapp')->firstOrFail();
    }

    public function templates(User $actor, Empresa $empresa, ?string $name = null): array
    {
        $integration = $this->integration($actor, $empresa);
        $query = ['fields' => 'id,name,language,status,category,components,parameter_format,rejected_reason', 'limit' => 100];
        if (filled($name)) {
            validator(['name' => $name], ['name' => ['required', 'regex:/^[a-z0-9_]{1,512}$/']])->validate();
            $query['name'] = $name;
        }
        $response = $this->request($integration, 'get', 'message_templates', $query);
        if (! is_array($response['data'] ?? null)) {
            throw new RuntimeException('A Meta não devolveu uma lista de modelos válida.');
        }

        return ['data' => array_values(array_map(fn ($row) => $this->template($row), $response['data'])),
            'more' => isset($response['paging']['next'])];
    }

    public function createTemplate(User $actor, Empresa $empresa, string $name, string $language): array
    {
        $integration = $this->integration($actor, $empresa);
        validator(compact('name', 'language'), [
            'name' => ['required', 'regex:/^[a-z0-9_]{1,512}$/'],
            'language' => ['required', 'in:pt_PT,pt_BR'],
        ])->validate();
        $response = $this->request($integration, 'post', 'message_templates', [
            'name' => $name, 'language' => $language, 'category' => self::TEMPLATE_CATEGORY,
            'components' => [
                ['type' => 'BODY', 'add_security_recommendation' => true],
                ['type' => 'BUTTONS', 'buttons' => [['type' => 'OTP', 'otp_type' => 'COPY_CODE']]],
            ],
        ]);
        if (! is_string($response['id'] ?? null) || ! is_string($response['status'] ?? null)) {
            throw new RuntimeException('Criação sem confirmação completa. Consulte a lista antes de repetir.');
        }

        return $this->template(array_merge($response, compact('name', 'language')));
    }

    public function inspectSender(User $actor, Empresa $empresa): array
    {
        $integration = $this->integration($actor, $empresa);
        $credentials = $integration->credentials();
        $phones = $this->request($integration, 'get', 'phone_numbers', [
            'fields' => 'id,display_phone_number,verified_name,platform_type,code_verification_status', 'limit' => 100,
        ]);
        $phone = collect($phones['data'] ?? [])->first(fn ($row) => (string) ($row['id'] ?? '') === (string) ($credentials['phone_number_id'] ?? ''));
        if (! $phone) {
            throw new RuntimeException('O Phone Number ID configurado não foi encontrado nesta WABA. Não altere o registo do WhatsApp Business para corrigir este teste.');
        }
        $apps = $this->request($integration, 'get', 'subscribed_apps');

        return ['waba_id' => (string) $credentials['business_account_id'], 'phone_number_id' => (string) $phone['id'],
            'sender_last_four' => substr(preg_replace('/\D/', '', $phone['display_phone_number'] ?? ''), -4),
            'verified_name' => (string) ($phone['verified_name'] ?? ''), 'platform_type' => (string) ($phone['platform_type'] ?? ''),
            'code_verification_status' => (string) ($phone['code_verification_status'] ?? ''),
            'subscribed_app_ids' => collect($apps['data'] ?? [])->map(fn ($row) => (string) ($row['whatsapp_business_api_data']['id'] ?? ''))->filter()->values()->all()];
    }

    public function validatePortalTemplate(User $actor, Empresa $empresa): array
    {
        $integration = $this->integration($actor, $empresa);
        $name = (string) ($integration->config['portal_access_template'] ?? '');
        if ($name === '') {
            throw new RuntimeException('Configure o nome do modelo de acesso ao portal.');
        }
        $language = $integration->config['default_language'] ?? 'pt_PT';
        $template = collect($this->templates($actor, $empresa, $name)['data'])
            ->first(fn ($row) => $row['name'] === $name && $row['language'] === $language);
        if (! $template || $template['status'] !== 'APPROVED') {
            throw new RuntimeException('O modelo do portal não está APPROVED neste nome e idioma. Estado: '.($template['status'] ?? 'não encontrado').'.');
        }
        $components = $template['components'];
        $body = collect($components)->first(fn ($row) => ($row['type'] ?? '') === 'BODY');
        preg_match_all('/\{\{\s*([^}]+?)\s*\}\}/', $body['text'] ?? '', $matches);
        $placeholders = array_values(array_unique($matches[1]));
        $buttons = collect($components)->first(fn ($row) => ($row['type'] ?? '') === 'BUTTONS')['buttons'] ?? [];
        $button = $buttons[0] ?? [];
        $copyCode = (($button['type'] ?? '') === 'OTP' && ($button['otp_type'] ?? '') === 'COPY_CODE')
            || (($button['type'] ?? '') === 'URL' && str_starts_with($button['url'] ?? '', 'https://www.whatsapp.com/otp/code/'));
        if ($template['category'] !== 'AUTHENTICATION' || ($template['parameter_format'] ?? 'POSITIONAL') !== 'POSITIONAL'
            || $placeholders !== ['1'] || count($buttons) !== 1 || ! $copyCode) {
            throw new RuntimeException('O modelo do portal deve ser AUTHENTICATION com BODY para um código {{1}} e botão Copiar código (OTP / COPY_CODE). Não seleccione o antigo modelo de link.');
        }

        return $template;
    }

    public function sendChannelTest(User $actor, Empresa $empresa, string $recipient): string
    {
        $integration = $this->integration($actor, $empresa);
        if (($integration->config['ambiente'] ?? '') !== 'teste') {
            throw new RuntimeException('O ensaio do canal só está disponível numa ligação marcada como teste.');
        }
        $phone = PortalWhatsAppService::phone($recipient);
        if (! $phone) {
            throw ValidationException::withMessages(['recipient' => 'Indique um número WhatsApp válido.']);
        }
        $sender = $this->inspectSender($actor, $empresa);
        if ($sender['platform_type'] !== 'CLOUD_API') {
            throw new RuntimeException('O remetente não foi confirmado como CLOUD_API. Nenhuma mensagem foi enviada; preserve a sessão WhatsApp Business.');
        }
        // Compare the complete numbers; suffixes are only for the masked display.
        $phones = $this->request($integration, 'get', 'phone_numbers', ['fields' => 'id,display_phone_number', 'limit' => 100]);
        $selected = collect($phones['data'] ?? [])->firstWhere('id', $sender['phone_number_id']);
        if (! $selected || PortalWhatsAppService::phone($selected['display_phone_number'] ?? '') === $phone) {
            throw new RuntimeException('O destinatário tem de ser diferente do remetente.');
        }
        $approved = collect($this->templates($actor, $empresa, 'hello_world')['data'])
            ->contains(fn ($row) => $row['name'] === 'hello_world' && $row['language'] === 'en_US' && $row['status'] === 'APPROVED');
        if (! $approved) {
            throw new RuntimeException('hello_world / en_US não está APPROVED nesta conta. Nenhuma mensagem foi enviada.');
        }

        return app(PortalWhatsAppService::class)->send($empresa->id, $phone, 'channel_test', []);
    }

    private function template(array $row): array
    {
        return array_intersect_key($row, array_flip(['id', 'name', 'language', 'status', 'category', 'components', 'parameter_format', 'rejected_reason']))
            + ['id' => '', 'name' => '', 'language' => '', 'status' => '', 'category' => '', 'components' => [], 'parameter_format' => 'POSITIONAL', 'rejected_reason' => ''];
    }

    private function request(EmpresaIntegracao $integration, string $method, string $edge, array $data = []): array
    {
        try {
            $credentials = $integration->credentials();
        } catch (\Throwable) {
            throw new RuntimeException('Não foi possível ler as credenciais da ligação Meta.');
        }
        $waba = (string) ($credentials['business_account_id'] ?? '');
        $token = (string) ($credentials['access_token'] ?? '');
        $version = (string) ($integration->config['graph_version'] ?? 'v27.0');
        if (! ctype_digit($waba) || $token === '' || ! preg_match('/^v\d+\.\d+$/', $version)) {
            throw new RuntimeException('Configure Access Token, WABA ID e versão Graph na ligação Meta desta empresa.');
        }
        try {
            $response = Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(15)->withoutRedirecting()
                ->{$method}("https://graph.facebook.com/{$version}/{$waba}/{$edge}", $data);
        } catch (\Throwable) {
            throw new RuntimeException('Ligação à Meta sem confirmação. Consulte a lista antes de repetir a criação ou o envio.');
        }
        if (! $response->successful()) {
            $code = $response->json('error.code');
            throw new RuntimeException('A Meta recusou a operação (HTTP '.$response->status().(is_int($code) ? ', código '.$code : '').'). Verifique permissões, validade do token e conta seleccionada.');
        }
        if (! is_array($response->json())) {
            throw new RuntimeException('Resposta Meta inválida. Consulte a lista antes de repetir.');
        }

        return $response->json();
    }
}
