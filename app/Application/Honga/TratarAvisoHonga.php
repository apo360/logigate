<?php

namespace App\Application\Honga;

use App\Domains\Integracoes\Enums\EstadoIntegracaoEnum;
use App\Domains\Integracoes\Enums\ProvedorIntegracaoEnum;
use App\Infrastructure\Honga\HongaProjectClient;
use App\Models\EmpresaIntegracao;
use App\Models\HongaSession;
use App\Models\HongaWebhook;
use App\Models\PagamentoOnline;
use App\Models\User;

class TratarAvisoHonga
{
    public function __construct(private HongaProjectClient $central) {}

    public function execute(HongaWebhook $delivery): void
    {
        if ($delivery->channel === 'pagamento') {
            $this->payment($delivery);
        } elseif (str_starts_with($delivery->event, 'logigate.')) {
            $this->connection($delivery);
        } else {
            $this->account($delivery);
        }
    }

    private function account(HongaWebhook $delivery): void
    {
        if (! in_array($delivery->event, ['user.updated', 'user.deleted', 'user.logout', 'session.revoked'], true)) {
            return;
        }
        $data = $delivery->payload;
        $id = filter_var($data['honga_user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (! $id) {
            throw new \RuntimeException('Identificador da conta ausente.');
        }
        $user = User::where('honga_user_id', $id)->lockForUpdate()->first();
        if (! $user) {
            return;
        }
        if (in_array($delivery->event, ['user.deleted', 'user.logout', 'session.revoked'], true)) {
            $sessions = HongaSession::where('user_id', $user->id);
            if ($delivery->event === 'user.logout') {
                if (! is_string($data['client_session_id'] ?? null) || $data['client_session_id'] === '') {
                    throw new \RuntimeException('Sessão ausente no aviso de saída.');
                }
                $sessions->whereKey($data['client_session_id']);
            }
            $sessions->update(['revoked_at' => now(), 'access_token' => null]);
            if ($delivery->event === 'user.deleted') {
                $user->forceFill(['honga_disabled_at' => now(), 'is_active' => false])->save();
            }
        } elseif ($delivery->event === 'user.updated') {
            $version = filter_var($data['profile_version'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (! $version) {
                throw new \RuntimeException('Versão de perfil ausente.');
            }
            if ($version <= $user->honga_profile_version || $user->honga_disabled_at) {
                return;
            }
            $profile = $data['data'] ?? [];
            if (is_string($profile['nome'] ?? null) && trim($profile['nome']) !== '') {
                $user->name = mb_substr($profile['nome'], 0, 255);
            }
            $email = $profile['email'] ?? null;
            if (is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL)
                && ! User::where('email', $email)->whereKeyNot($user->id)->exists()) {
                $user->email = $email;
            }
            $user->honga_profile_version = $version;
            $user->save();
        }
    }

    private function connection(HongaWebhook $delivery): void
    {
        $data = $delivery->payload;
        $pedido = $data['pedido'] ?? null;
        if (! is_string($pedido) || $pedido === '') {
            throw new \RuntimeException('Pedido de ligação ausente.');
        }
        $integration = EmpresaIntegracao::where('provedor', ProvedorIntegracaoEnum::HongayetuFacturacao->value)
            ->where('config->ligacao_pedido', $pedido)->lockForUpdate()->first();
        if (! $integration) {
            return;
        }
        if ($delivery->event === 'logigate.ligacao_aceite') {
            if (($data['estado'] ?? null) !== 'activa') {
                throw new \RuntimeException('Estado da ligação inválido.');
            }
            // The signed notice never carries credentials. Collect them from the central.
            $result = $this->central->send('services', 'POST', 'pedidos-de-ligacao/'.rawurlencode($pedido).'/token');
            $remote = $result['data'] ?? [];
            if (($remote['pedido'] ?? null) !== $pedido || ! is_string($remote['token'] ?? null) || $remote['token'] === '') {
                throw new \RuntimeException('Token da ligação inválido.');
            }
            app(LigarEmpresaAoLogigate::class)->activar($integration, $remote);

            return;
        } elseif (in_array($delivery->event, ['logigate.ligacao_recusada', 'logigate.pedido_expirado'], true)) {
            $state = $delivery->event === 'logigate.ligacao_recusada' ? 'recusada' : 'expirada';
            if (($data['estado'] ?? null) !== $state) {
                throw new \RuntimeException('Estado da ligação inválido.');
            }
            $integration->config = array_merge($integration->config ?? [], ['ligacao_estado' => $state]);
            $integration->estado = EstadoIntegracaoEnum::Inactivo;
            $integration->ultimo_erro = mb_substr((string) ($data['motivo'] ?? 'O pedido de ligação terminou.'), 0, 1000);
        } else {
            return;
        }
        $integration->save();
    }

    private function payment(HongaWebhook $delivery): void
    {
        $data = $delivery->payload;
        if (! in_array($delivery->event, [
            'facturacao.factura.aprovada', 'facturacao.factura.anulada',
            'facturacao.factura.recusada', 'gateway.referencia.paga',
        ], true)) {
            return;
        }
        $invoiceId = filter_var($data['factura']['id'] ?? $data['cobranca']['factura_id'] ?? null,
            FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (! $invoiceId) {
            throw new \RuntimeException('Factura ausente no aviso.');
        }
        // Only an explicit remote invoice mapping can activate a local subscription.
        // Metadata from a notice is never a lookup key for a local company or subscription.
        $payment = PagamentoOnline::where('honga_factura_id', $invoiceId)->first();
        if (! $payment || $payment->status === PagamentoOnline::STATUS_PAID) {
            return;
        }
        app(CobrarPlanoPelaCentral::class)->reconcile($payment);
        if (! in_array($payment->fresh()->status, ['paid', 'failed'], true)) {
            throw new \RuntimeException('A central ainda não confirmou o estado final da factura.');
        }
    }
}
