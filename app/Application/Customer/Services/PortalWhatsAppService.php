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

    public function send(int $empresaId, string $phone, string $purpose, array $parameters): string
    {
        $phone = self::phone($phone);
        if (! $phone) {
            throw new PortalWhatsAppException('missing_number');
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
            'email_notice' => 'portal_email_notice_template',
            default => throw new RuntimeException('Tipo de mensagem WhatsApp inválido.'),
        };
        $template = (string) ($config[$field] ?? '');
        $language = (string) ($config['default_language'] ?? 'pt_PT');
        $version = (string) ($config['graph_version'] ?? 'v27.0');
        $numberId = (string) ($credentials['phone_number_id'] ?? '');
        $token = (string) ($credentials['access_token'] ?? '');
        if (! preg_match('/^[a-z0-9_]{1,512}$/', $template) || ! preg_match('/^v\d+\.\d+$/', $version)
            || ! preg_match('/^[a-z]{2,3}(?:_[A-Z]{2})?$/', $language) || ! ctype_digit($numberId) || $token === '') {
            throw new PortalWhatsAppException('configuration');
        }
        try {
            // Do not retry message POSTs or follow redirects with credentials.
            $response = Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(15)->withoutRedirecting()
                ->post("https://graph.facebook.com/{$version}/{$numberId}/messages", [
                    'messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $phone,
                    'type' => 'template', 'template' => [
                        'name' => $template, 'language' => ['code' => $language],
                        'components' => [['type' => 'body', 'parameters' => array_map(
                            fn ($value) => ['type' => 'text', 'text' => (string) $value], $parameters,
                        )]],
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
