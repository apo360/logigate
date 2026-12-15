<?php

namespace App\Application\Customer\Services;

use App\Application\Customer\Exceptions\PortalWhatsAppException;
use App\Application\Integracoes\Services\IntegracaoResolverService;
use App\Domains\Integracoes\Enums\ProvedorIntegracaoEnum;
use App\Domains\Integracoes\Enums\TipoIntegracaoEnum;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PortalWhatsAppService
{
    public function __construct(private readonly IntegracaoResolverService $integracoes) {}

    public static function phone(?string $value): ?string
    {
        $value = trim((string) $value);
        if (! preg_match('/^\+?[0-9\s().-]+$/', $value)) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $value);
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (preg_match('/^9\d{8}$/', $digits)) {
            $digits = '244'.$digits;
        }

        return preg_match('/^[1-9]\d{9,14}$/', $digits) ? $digits : null;
    }

    public function send(int $empresaId, string $phone, string $purpose, #[\SensitiveParameter] array $parameters): string
    {
        $phone = self::phone($phone);
        if (! $phone) {
            throw new PortalWhatsAppException('missing_number');
        }
        if ($purpose === 'access_link' && (count($parameters) !== 3
            || parse_url((string) ($parameters[2] ?? ''), PHP_URL_SCHEME) !== 'https')) {
            throw new PortalWhatsAppException('insecure_url');
        }
        if ($purpose === 'access_otp' && (count($parameters) !== 1 || ! preg_match('/^[0-9]{8}$/D', (string) ($parameters[0] ?? '')))) {
            throw new PortalWhatsAppException('configuration');
        }
        try {
            $integration = $this->integracoes->resolveForEmpresaId($empresaId, TipoIntegracaoEnum::WhatsApp, ProvedorIntegracaoEnum::MetaWhatsApp);
            $credentials = $integration->credentials();
        } catch (\Throwable) {
            throw new PortalWhatsAppException('configuration');
        }
        $config = $integration->config ?? [];
        $field = match ($purpose) {
            'access_link' => 'portal_access_template',
            'access_otp' => 'portal_access_template',
            'email_notice' => 'portal_email_notice_template',
            'channel_test' => null,
            default => throw new RuntimeException('Tipo de mensagem WhatsApp inválido.'),
        };
        if ($purpose === 'channel_test' && (($config['ambiente'] ?? '') !== 'teste' || $parameters !== [])) {
            throw new PortalWhatsAppException('configuration');
        }
        $template = $purpose === 'channel_test' ? 'hello_world' : (string) ($config[$field] ?? '');
        $language = $purpose === 'channel_test' ? 'en_US' : (string) ($config['default_language'] ?? 'pt_PT');
        $version = (string) ($config['graph_version'] ?? 'v27.0');
        $numberId = (string) ($credentials['phone_number_id'] ?? '');
        $token = (string) ($credentials['access_token'] ?? '');
        if (! preg_match('/^[a-z0-9_]{1,512}$/', $template) || ! preg_match('/^v\d+\.\d+$/', $version)
            || ! preg_match('/^[a-z]{2,3}(?:_[A-Z]{2})?$/', $language) || ! ctype_digit($numberId) || $token === '') {
            throw new PortalWhatsAppException('configuration');
        }
        try {
            $components = $parameters === [] ? [] : [['type' => 'body', 'parameters' => array_map(
                fn ($value) => ['type' => 'text', 'text' => (string) $value], $parameters,
            )]];
            if ($purpose === 'access_otp') {
                // COPY_CODE is represented by Meta as a URL button when sending.
                $components[] = ['type' => 'button', 'sub_type' => 'url', 'index' => '0',
                    'parameters' => [['type' => 'text', 'text' => (string) $parameters[0]]]];
            }
            // Do not retry message POSTs or follow redirects with credentials.
            $response = Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(15)->withoutRedirecting()
                ->post("https://graph.facebook.com/{$version}/{$numberId}/messages", [
                    'messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $phone,
                    'type' => 'template', 'template' => [
                        'name' => $template, 'language' => ['code' => $language],
                        ...($components === [] ? [] : ['components' => $components]),
                    ],
                ]);
        } catch (\Throwable) {
            throw new PortalWhatsAppException('transport', uncertain: true);
        }
        if (! $response->successful() || ! is_string($response->json('messages.0.id')) || $response->json('messages.0.id') === '') {
            throw new PortalWhatsAppException('provider', uncertain: $response->serverError() || $response->successful());
        }

        return $response->json('messages.0.id');
    }
}
