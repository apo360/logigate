<?php

namespace Tests\Feature\Honga;

use App\Application\Honga\TratarAvisoHonga;
use App\Jobs\ProcessarAvisoHonga;
use App\Models\HongaSession;
use App\Models\HongaWebhook;
use App\Models\User;
use App\Models\Empresa;
use App\Models\Plano;
use App\Models\Subscricao;
use App\Models\PagamentoOnline;
use App\Models\EmpresaIntegracao;
use App\Actions\Subscriptions\ActivateSubscriptionAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class HongaWebhookTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(getenv('V1_TEST_DATABASE') ?: 'logigate_testing', config('database.connections.mysql.database'));
        config(['honga.webhook_secret' => 'webhook-secret']);
        Bus::fake();
        Http::preventStrayRequests();
    }

    public function test_each_channel_requires_its_own_raw_body_signature(): void
    {
        $payload = json_encode(['event' => 'user.updated', 'event_id' => (string) Str::uuid()]);
        $this->call('POST', '/honga-auth/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json'], $payload)->assertUnauthorized();
        $this->call('POST', '/webhooks/honga-yetu', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_HONGA_SIGNATURE' => hash_hmac('sha256', $payload, 'webhook-secret'),
        ], $payload)->assertUnauthorized();
        $this->call('POST', '/honga-auth/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_HONGA_SIGNATURE' => hash_hmac('sha256', $payload, 'webhook-secret'),
        ], $payload.' ')->assertUnauthorized();
        Bus::assertNothingDispatched();
    }

    public function test_duplicate_notices_are_stored_once_and_processing_is_idempotent(): void
    {
        $user = $this->centralUser();
        $payload = ['event' => 'user.updated', 'event_id' => (string) Str::uuid(), 'honga_user_id' => $user->honga_user_id,
            'profile_version' => 2, 'data' => ['nome' => 'Nome actualizado', 'email' => $user->email]];
        $this->send($payload)->assertStatus(202);
        $this->send($payload)->assertStatus(202);
        $this->assertSame(1, HongaWebhook::where('event_id', $payload['event_id'])->count());
        $delivery = HongaWebhook::where('event_id', $payload['event_id'])->firstOrFail();
        $this->assertStringNotContainsString('Nome actualizado', $delivery->getRawOriginal('payload'));
        $job = new ProcessarAvisoHonga($delivery->id);
        $job->handle(app(TratarAvisoHonga::class));
        $processed = $delivery->fresh()->processed_at;
        $job->handle(app(TratarAvisoHonga::class));
        $this->assertEquals($processed, $delivery->fresh()->processed_at);
        $this->assertSame('Nome actualizado', $user->fresh()->name);
        $payload['event_id'] = (string) Str::uuid();
        $payload['profile_version'] = 1;
        $payload['data']['nome'] = 'Versão antiga';
        $this->send($payload)->assertStatus(202);
        (new ProcessarAvisoHonga(HongaWebhook::where('event_id', $payload['event_id'])->value('id')))->handle(app(TratarAvisoHonga::class));
        $this->assertSame('Nome actualizado', $user->fresh()->name);
    }

    public function test_account_revocation_revokes_all_of_that_accounts_sessions_only(): void
    {
        $user = $this->centralUser();
        $other = $this->centralUser();
        foreach ([$user, $other] as $account) {
            HongaSession::create(['id' => (string) Str::uuid(), 'user_id' => $account->id, 'access_token' => 'token', 'expires_at' => now()->addHour()]);
        }
        $payload = ['event' => 'session.revoked', 'event_id' => (string) Str::uuid(), 'honga_user_id' => $user->honga_user_id];
        $this->send($payload)->assertStatus(202);
        (new ProcessarAvisoHonga(HongaWebhook::where('event_id', $payload['event_id'])->value('id')))->handle(app(TratarAvisoHonga::class));
        $this->assertNotNull(HongaSession::where('user_id', $user->id)->first()->revoked_at);
        $this->assertNull(HongaSession::where('user_id', $other->id)->first()->revoked_at);
    }

    public function test_unknown_payment_metadata_cannot_activate_a_subscription(): void
    {
        $payload = ['event' => 'facturacao.factura.aprovada', 'factura' => ['id' => 987654321],
            'metadata' => ['subscricao_id' => 1, 'empresa_id' => 1]];
        $this->send($payload, true)->assertStatus(202);
        $id = HongaWebhook::where('channel', 'pagamento')->where('event_id', hash('sha256', json_encode($payload)))->value('id');
        (new ProcessarAvisoHonga($id))->handle(app(TratarAvisoHonga::class));
        Http::assertNothingSent();
        $this->assertNotNull(HongaWebhook::findOrFail($id)->processed_at);
    }

    public function test_unsigned_event_header_cannot_turn_a_signed_logout_into_deletion(): void
    {
        $user = $this->centralUser();
        $session = HongaSession::create(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'expires_at' => now()->addHour()]);
        $payload = ['event_id' => (string) Str::uuid(), 'honga_user_id' => $user->honga_user_id, 'client_session_id' => $session->id];
        $raw = json_encode($payload);
        $this->call('POST', '/honga-auth/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_HONGA_EVENT' => 'user.deleted',
            'HTTP_X_HONGA_SIGNATURE' => hash_hmac('sha256', $raw, 'webhook-secret'),
        ], $raw)->assertStatus(202);
        $delivery = HongaWebhook::where('event_id', $payload['event_id'])->firstOrFail();
        (new ProcessarAvisoHonga($delivery->id))->handle(app(TratarAvisoHonga::class));
        $this->assertNotNull($session->fresh()->revoked_at);
        $this->assertNull($user->fresh()->honga_disabled_at);
    }

    public function test_payment_activates_only_the_mapped_company_subscription_after_central_confirmation(): void
    {
        [$payment, $subscription] = $this->payment();
        config(['honga.billing_url' => 'https://central.test/api/v1/facturacao']);
        Http::fake(['central.test/api/v1/facturacao/facturas/'.$payment->honga_factura_id => Http::response([
            'estado' => 'ok', 'factura' => ['id' => $payment->honga_factura_id, 'total' => 15000, 'estado' => 1, 'recibo_id' => 98765],
        ])]);
        $this->mock(ActivateSubscriptionAction::class)->shouldReceive('execute')->once()
            ->withArgs(fn ($actual) => $actual->id === $subscription->id && $actual->empresa_id === $payment->empresa_id);
        $payload = ['event' => 'facturacao.factura.aprovada', 'factura' => ['id' => $payment->honga_factura_id],
            'metadata' => ['subscricao_id' => 99999, 'empresa_id' => 99999]];
        $this->send($payload, true)->assertStatus(202);
        $delivery = HongaWebhook::where('channel', 'pagamento')->where('event_id', hash('sha256', json_encode($payload)))->firstOrFail();
        $job = new ProcessarAvisoHonga($delivery->id);
        $job->handle(app(TratarAvisoHonga::class));
        $job->handle(app(TratarAvisoHonga::class));
        $this->assertSame('paid', $payment->fresh()->status);
    }

    public function test_amount_mismatch_leaves_payment_unpaid_and_notice_available_for_retry(): void
    {
        [$payment] = $this->payment();
        config(['honga.billing_url' => 'https://central.test/api/v1/facturacao']);
        Http::fake(['central.test/api/v1/facturacao/facturas/'.$payment->honga_factura_id => Http::response([
            'estado' => 'ok', 'factura' => ['id' => $payment->honga_factura_id, 'total' => 1, 'estado' => 1, 'recibo_id' => 98765],
        ])]);
        $this->mock(ActivateSubscriptionAction::class)->shouldNotReceive('execute');
        $payload = ['event' => 'facturacao.factura.aprovada', 'factura' => ['id' => $payment->honga_factura_id]];
        $this->send($payload, true)->assertStatus(202);
        $delivery = HongaWebhook::where('channel', 'pagamento')->where('event_id', hash('sha256', json_encode($payload)))->firstOrFail();
        try {
            (new ProcessarAvisoHonga($delivery->id))->handle(app(TratarAvisoHonga::class));
            $this->fail('A diferença de valor deveria impedir a activação.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Factura não corresponde à cobrança local.', $error->getMessage());
        }
        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertNull($delivery->fresh()->processed_at);
        $this->assertSame(1, $delivery->fresh()->attempts);
    }

    public function test_connection_notice_collects_the_company_token_once_from_the_central(): void
    {
        $empresa = Empresa::create(['Empresa' => 'Empresa de teste '.Str::uuid(), 'NIF' => (string) random_int(1000000000, 9999999999),
            'Endereco_completo' => 'Ambiente de teste']);
        $pedido = (string) Str::uuid();
        $integration = EmpresaIntegracao::create(['empresa_id' => $empresa->id, 'tipo' => 'facturacao',
            'provedor' => 'hongayetu_facturacao', 'estado' => 'em_configuracao', 'config' => ['ligacao_pedido' => $pedido]]);
        config(['honga.services_url' => 'https://central.test/api/v1/servicos/logigate']);
        Http::fake(['central.test/api/v1/servicos/logigate/pedidos-de-ligacao/'.$pedido.'/token' => Http::response([
            'estado' => 'ok', 'data' => ['pedido' => $pedido, 'token' => 'company-secret', 'empresa_id' => 123, 'estabelecimento_id' => 456],
        ])]);
        $payload = ['event_id' => (string) Str::uuid(), 'pedido' => $pedido, 'estado' => 'activa'];
        $this->send($payload)->assertStatus(202);
        $delivery = HongaWebhook::where('event_id', $payload['event_id'])->firstOrFail();
        $job = new ProcessarAvisoHonga($delivery->id);
        $job->handle(app(TratarAvisoHonga::class));
        $job->handle(app(TratarAvisoHonga::class));
        $integration->refresh();
        $this->assertSame('company-secret', $integration->credentials()['api_token']);
        $this->assertStringNotContainsString('company-secret', $integration->getRawOriginal('credentials_encrypted'));
        $this->assertSame('activo', $integration->estado->value);
        $this->assertSame(456, $integration->config['estabelecimento_id']);
        Http::assertSentCount(1);
    }

    private function payment(): array
    {
        $empresa = Empresa::create(['Empresa' => 'Empresa de teste '.Str::uuid(), 'NIF' => (string) random_int(1000000000, 9999999999),
            'Endereco_completo' => 'Ambiente de teste']);
        $plano = Plano::create(['codigo' => Str::random(12), 'nome' => 'Plano de teste', 'descricao' => 'Plano de teste', 'preco_mensal' => 15000]);
        $subscription = Subscricao::create(['empresa_id' => $empresa->id, 'plano_id' => $plano->id, 'status' => 'pendente',
            'modalidade_pagamento' => 'monthly']);
        $payment = PagamentoOnline::create(['empresa_id' => $empresa->id, 'subscription_id' => $subscription->id,
            'method' => 'REF', 'merchant_transaction_id' => (string) Str::uuid(), 'amount' => 15000,
            'currency' => 'AOA', 'status' => 'pending', 'idempotency_key' => (string) Str::uuid(),
            'honga_factura_id' => random_int(10000000, 20000000)]);

        return [$payment, $subscription];
    }

    private function centralUser(): User
    {
        $user = User::create(['name' => 'Conta de teste', 'email' => Str::uuid().'@example.test', 'password' => 'random-password']);
        $user->forceFill(['honga_user_id' => random_int(10000000, 20000000)])->save();
        return $user;
    }

    private function send(array $payload, bool $payment = false)
    {
        $raw = json_encode($payload);
        return $this->call('POST', $payment ? '/webhooks/honga-yetu' : '/honga-auth/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            $payment ? 'HTTP_X_PAYYETU_SIGNATURE' : 'HTTP_X_HONGA_SIGNATURE' => hash_hmac('sha256', $raw, 'webhook-secret'),
        ], $raw);
    }
}
