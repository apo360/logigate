<?php

namespace Tests\Feature\Honga;

use App\Application\Billing\Contracts\RefPaymentGateway;
use App\Application\Billing\DTOs\PaymentGatewayResult;
use App\Application\Billing\DTOs\StartCheckoutData;
use App\Application\Billing\UseCases\HandleAppyPayWebhook;
use App\Application\Billing\UseCases\StartCheckout;
use App\Application\Honga\CobrarPlanoPelaCentral;
use App\Application\Honga\LigarEmpresaAoLogigate;
use App\Domains\Billing\Enums\PaymentMethod;
use App\Domains\Billing\Enums\PaymentStatus;
use App\Infrastructure\Honga\HongaRequestException;
use App\Models\Empresa;
use App\Models\EmpresaIntegracao;
use App\Models\HongaOperation;
use App\Models\HongaSession;
use App\Models\PagamentoOnline;
use App\Models\Plano;
use App\Models\Subscricao;
use App\Models\User;
use App\Support\CompanyRbac;
use App\Support\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CentralCompanyAndCheckoutTest extends TestCase
{
    use DatabaseTransactions;

    private int $invoiceState = 0;

    private string $chargeState = 'pendente';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(getenv('V1_TEST_DATABASE') ?: 'logigate_testing', config('database.connections.mysql.database'));
        config(['honga.services_url' => 'https://central.test/services', 'honga.billing_url' => 'https://central.test/billing', 'honga.timeout' => 2]);
        Http::preventStrayRequests();
    }

    private function tenant(): array
    {
        $user = User::create(['name' => 'Conta fictícia', 'email' => Str::uuid().'@example.test', 'password' => 'random-password']);
        $user->forceFill(['honga_user_id' => random_int(10000000, 20000000)])->save();
        $empresa = Empresa::create(['Empresa' => 'Teste '.Str::uuid(), 'NIF' => (string) random_int(1000000000, 9999999999), 'Endereco_completo' => 'Luanda', 'Email' => $user->email, 'Contacto_movel' => '923456789']);
        $user->empresas()->attach($empresa->id);
        $this->actingAs($user);
        TenantContext::setEmpresa($user, $empresa);
        CompanyRbac::within($empresa->id, function () use ($user, $empresa) {
            $role = new Role(['name' => 'Administrador', 'guard_name' => 'web', 'empresa_id' => $empresa->id]);
            $role->save();
            $user->assignRole($role);
        });

        return [$user, $empresa];
    }

    private function pending(Empresa $empresa): Subscricao
    {
        $plan = Plano::create(['codigo' => Str::random(12), 'nome' => 'Plano pago', 'descricao' => 'Teste', 'status' => 'activo', 'preco_mensal' => 1000, 'is_free' => false]);

        return Subscricao::create(['empresa_id' => $empresa->id, 'plano_id' => $plan->id, 'status' => 'pendente', 'modalidade_pagamento' => 'monthly', 'valor_pago' => 1000]);
    }

    private function billingFake(int $state = 0, float $total = 1140): void
    {
        $this->invoiceState = $state;
        Http::fake(function ($request) use ($total) {
            if (str_ends_with($request->url(), '/cobranca')) {
                return Http::response(['cobranca' => ['uuid' => 'charge-1', 'metodo' => $request['metodo_pagamento'] ?? 'ref', 'estado' => $this->chargeState, 'valor' => 1140, 'numero_entidade' => '99999', 'numero_referencia' => '123456789', 'data_limite' => now()->addDays(7)->toIso8601String()]]);
            }

            return Http::response(['factura' => ['id' => 87654, 'total' => $total, 'estado' => $this->invoiceState, 'recibo_id' => $this->invoiceState === 1 ? 87655 : null]]);
        });
    }

    public function test_new_company_is_created_once_with_encrypted_credentials_and_mapping(): void
    {
        [$user,$empresa] = $this->tenant();
        Http::fake(['central.test/services/empresas' => Http::response(['data' => ['empresa_id' => 12, 'estabelecimento_id' => 24, 'token' => 'company-secret']], 201)]);
        $link = app(LigarEmpresaAoLogigate::class);
        $integration = $link->execute($empresa, $user, ['categoria_id' => 1, 'provincia_id' => 1]);
        $link->execute($empresa, $user);
        $this->assertSame('company-secret', $integration->credentials()['api_token']);
        $this->assertSame(24, $integration->config['estabelecimento_id_padrao']);
        $this->assertStringNotContainsString('company-secret', $integration->getRawOriginal('credentials_encrypted'));
        $this->assertStringNotContainsString($user->email, HongaOperation::where('purpose', 'empresa')->where('subject_id', $empresa->id)->first()->getRawOriginal('payload'));
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r->hasHeader('Idempotency-Key') && $r['honga_user_id'] === $user->honga_user_id);
    }

    public function test_duplicate_nif_creates_one_pending_request_and_collects_token_after_acceptance(): void
    {
        [$user,$empresa] = $this->tenant();
        Http::fake([
            'central.test/services/empresas' => Http::response(['codigo_erro' => 'NIF_JA_EXISTE', 'texto' => 'Já existe.'], 409),
            'central.test/services/pedidos-de-ligacao' => Http::response(['pedido' => ['id' => 'pedido-1', 'estado' => 'pendente']], 202),
            'central.test/services/pedidos-de-ligacao/pedido-1' => Http::sequence()->push(['pedido' => ['id' => 'pedido-1', 'estado' => 'pendente']])->push(['pedido' => ['id' => 'pedido-1', 'estado' => 'pendente']])->push(['pedido' => ['id' => 'pedido-1', 'estado' => 'activa']]),
        ]);
        $link = app(LigarEmpresaAoLogigate::class);
        $integration = $link->execute($empresa, $user);
        $link->execute($empresa, $user);
        $this->assertSame('pendente', $integration->config['ligacao_estado']);
        Http::assertSentCount(4);
        Http::fake([
            'central.test/services/pedidos-de-ligacao/pedido-1/token' => Http::response(['data' => ['pedido' => 'pedido-1', 'token' => 'accepted-secret', 'empresa_id' => 11, 'estabelecimento_id' => 22]]),
        ]);
        $this->assertSame('accepted-secret', $link->verificar($integration)->credentials()['api_token']);
    }

    public function test_company_network_retry_reuses_the_persisted_request_key(): void
    {
        [$user,$empresa] = $this->tenant();
        $keys = [];
        Http::fake(function ($r) use (&$keys) {
            $keys[] = $r->header('Idempotency-Key')[0];
            if (count($keys) === 1) {
                throw new ConnectionException('timeout');
            }

            return Http::response(['data' => ['empresa_id' => 1, 'estabelecimento_id' => 2, 'token' => 'secret']]);
        });
        try {
            app(LigarEmpresaAoLogigate::class)->execute($empresa, $user);
        } catch (ConnectionException $e) {
        }
        app(LigarEmpresaAoLogigate::class)->execute($empresa, $user);
        $this->assertCount(2, $keys);
        $this->assertSame($keys[0], $keys[1]);
    }

    public function test_checkout_reuses_one_proforma_and_payment_when_retried_or_method_changes(): void
    {
        [$user,$empresa] = $this->tenant();
        $sub = $this->pending($empresa);
        $this->billingFake();
        $checkout = app(StartCheckout::class);
        $first = $checkout->execute(new StartCheckoutData($user->id, $empresa->id, PaymentMethod::REF));
        $second = $checkout->execute(new StartCheckoutData($user->id, $empresa->id, PaymentMethod::GPO, '923456789'));
        $this->assertSame($first->paymentId, $second->paymentId);
        $this->assertSame(1, PagamentoOnline::where('subscription_id', $sub->id)->count());
        $this->assertSame(87654, PagamentoOnline::where('subscription_id', $sub->id)->first()->honga_factura_id);
        $this->assertCount(1, Http::recorded(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/facturas')));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/facturas') && (float) $r['linhas'][0]['preco'] === 1140.0);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/cobranca') && $r['metodo_pagamento'] === 'gpo' && $r['trocar_metodo'] === true);
    }

    public function test_confirmed_payment_activates_once_and_appypay_cannot_confirm_it(): void
    {
        [$user,$empresa] = $this->tenant();
        $sub = $this->pending($empresa);
        $this->billingFake();
        app(StartCheckout::class)->execute(new StartCheckoutData($user->id, $empresa->id, PaymentMethod::REF));
        $payment = PagamentoOnline::where('subscription_id', $sub->id)->firstOrFail();
        $result = app(HandleAppyPayWebhook::class)->execute(['merchantTransactionId' => $payment->merchant_transaction_id, 'responseStatus' => ['status' => 'Success']], '{}', (string) Str::uuid());
        $this->assertSame('payment_not_found', $result->result);
        $this->assertSame('pending', $payment->fresh()->status);
        $this->billingFake(1);
        app(CobrarPlanoPelaCentral::class)->reconcile($payment);
        $activated = $sub->fresh()->activated_at;
        app(CobrarPlanoPelaCentral::class)->reconcile($payment->fresh());
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertNotNull($activated);
        $this->assertEquals($activated, $sub->fresh()->activated_at);
    }

    public function test_mismatching_proforma_never_starts_a_charge(): void
    {
        [$user,$empresa] = $this->tenant();
        $sub = $this->pending($empresa);
        $this->billingFake(0, 1);
        try {
            app(StartCheckout::class)->execute(new StartCheckoutData($user->id, $empresa->id, PaymentMethod::REF));
            $this->fail('Expected mismatch');
        } catch (\RuntimeException $e) {
            $this->assertSame('Factura não corresponde à cobrança local.', $e->getMessage());
        }
        $this->assertNull(PagamentoOnline::where('subscription_id', $sub->id)->first()->honga_factura_id);
        $this->assertNull($sub->fresh()->activated_at);
        Http::assertSentCount(1);
    }

    public function test_other_company_and_non_member_cannot_initiate_remote_operations(): void
    {
        [$user,$empresa] = $this->tenant();
        $sub = $this->pending($empresa);
        $other = User::create(['name' => 'Outra conta', 'email' => Str::uuid().'@example.test', 'password' => 'password']);
        try {
            app(LigarEmpresaAoLogigate::class)->execute($empresa, $other);
            $this->fail('Expected denial');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        try {
            app(CobrarPlanoPelaCentral::class)->execute($sub, $other, PaymentMethod::REF, null);
            $this->fail('Expected denial');
        } catch (AuthorizationException $e) {
            $this->assertNotEmpty($e->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_unrelated_conflict_does_not_silently_request_a_link(): void
    {
        [$user,$empresa] = $this->tenant();
        Http::fake(['central.test/services/empresas' => Http::response(['codigo_erro' => 'LIGACAO_TERMINADA', 'texto' => 'A ligação terminou.'], 409)]);
        try {
            app(LigarEmpresaAoLogigate::class)->execute($empresa, $user);
            $this->fail('Expected central error');
        } catch (HongaRequestException $e) {
            $this->assertSame('A ligação terminou.', $e->getMessage());
        }
        Http::assertSentCount(1);
    }

    public function test_invoice_response_lost_on_network_retry_uses_same_key_and_one_local_payment(): void
    {
        [$user,$empresa] = $this->tenant();
        $sub = $this->pending($empresa);
        $keys = [];
        Http::fake(function ($r) use (&$keys) {
            if ($r->method() === 'POST' && str_ends_with($r->url(), '/facturas')) {
                $keys[] = $r->header('Idempotency-Key')[0];
                if (count($keys) === 1) {
                    throw new ConnectionException('timeout after creation');
                }
            }
            if (str_ends_with($r->url(), '/cobranca')) {
                return Http::response(['cobranca' => ['uuid' => 'charge', 'valor' => 1140]]);
            }

            return Http::response(['factura' => ['id' => 87654, 'total' => 1140, 'estado' => 0]]);
        });
        try {
            app(StartCheckout::class)->execute(new StartCheckoutData($user->id, $empresa->id, PaymentMethod::REF));
        } catch (ConnectionException $e) {
        }
        app(StartCheckout::class)->execute(new StartCheckoutData($user->id, $empresa->id, PaymentMethod::REF));
        $this->assertCount(2, $keys);
        $this->assertSame($keys[0], $keys[1]);
        $this->assertSame(1, PagamentoOnline::where('subscription_id', $sub->id)->count());
    }

    public function test_cancelled_invoice_fails_payment_without_activating_subscription(): void
    {
        [$user,$empresa] = $this->tenant();
        $sub = $this->pending($empresa);
        $this->billingFake();
        app(StartCheckout::class)->execute(new StartCheckoutData($user->id, $empresa->id, PaymentMethod::REF));
        $payment = PagamentoOnline::where('subscription_id', $sub->id)->firstOrFail();
        $this->invoiceState = 2;
        app(CobrarPlanoPelaCentral::class)->reconcile($payment);
        $this->assertSame('failed', $payment->fresh()->status);
        $this->assertNull($sub->fresh()->activated_at);
    }

    public function test_registration_automatically_links_company_after_local_commit(): void
    {
        $user = User::create(['name' => 'Nova conta', 'email' => Str::uuid().'@example.test', 'password' => 'random-password', 'is_active' => true]);
        $user->forceFill(['honga_user_id' => random_int(10000000, 20000000)])->save();
        $session = HongaSession::create(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'expires_at' => now()->addHour()]);
        Http::fake(['central.test/services/empresas' => Http::response(['data' => ['empresa_id' => 12, 'estabelecimento_id' => 24, 'token' => 'new-company-secret']], 201), 'central.test/services/catalogo*' => Http::response(['data' => ['categorias' => [['id' => 1, 'nome' => 'Serviços']], 'provincias' => [['id' => 1, 'nome' => 'Luanda']]]])]);
        $this->actingAs($user)->withSession(['honga_session_id' => $session->id])->get(route('honga.registo'))->assertOk()->assertSee('Serviços');
        $this->actingAs($user)->withSession(['honga_session_id' => $session->id])->post(route('honga.registo.store'), [
            'empresa' => 'Nova empresa '.Str::uuid(), 'nif' => (string) random_int(1000000000, 9999999999), 'endereco' => 'Luanda',
            'telefone' => '923456789', 'categoria_id' => 1, 'provincia_id' => 1, 'sector_actuacao' => 'Despacho aduaneiro',
        ])->assertRedirect(route('honga.ligacao'));
        $empresa = $user->empresas()->firstOrFail();
        $integration = EmpresaIntegracao::where('empresa_id', $empresa->id)->where('provedor', 'hongayetu_facturacao')->firstOrFail();
        $this->assertSame('activo', $integration->estado->value);
        $this->assertSame($empresa->id, TenantContext::empresaId($user));
        $this->get(route('honga.ligacao'))->assertOk()->assertSee('activa')->assertDontSee('new-company-secret');
    }

    public function test_refused_request_requires_explicit_renewal_with_a_new_request_key(): void
    {
        [$user,$empresa] = $this->tenant();
        $keys = [];
        Http::fake(function ($r) use (&$keys) {
            if (str_ends_with($r->url(), '/empresas')) {
                return Http::response(['codigo_erro' => 'NIF_JA_EXISTE'], 409);
            }
            if ($r->method() === 'POST') {
                $keys[] = $r->header('Idempotency-Key')[0];

                return Http::response(['pedido' => ['id' => 'pedido-'.count($keys), 'estado' => 'pendente']], 202);
            }
            $id = str_ends_with($r->url(), '/pedido-1') ? 'pedido-1' : 'pedido-2';

            return Http::response(['pedido' => ['id' => $id, 'estado' => $id === 'pedido-1' ? 'recusada' : 'pendente', 'motivo' => 'Recusado pelo administrador']]);
        });
        $link = app(LigarEmpresaAoLogigate::class);
        $integration = $link->execute($empresa, $user);
        $this->assertSame('recusada', $integration->config['ligacao_estado']);
        $link->execute($empresa, $user);
        $this->assertCount(1, $keys);
        $integration = $link->execute($empresa, $user, [], true);
        $this->assertSame('pendente', $integration->config['ligacao_estado']);
        $this->assertCount(2, $keys);
        $this->assertNotSame($keys[0], $keys[1]);
    }

    public function test_without_central_configuration_checkout_keeps_the_existing_gateway(): void
    {
        [$user,$empresa] = $this->tenant();
        $sub = $this->pending($empresa);
        config(['honga.billing_url' => null]);
        $this->mock(RefPaymentGateway::class)->shouldReceive('create')->once()
            ->andReturn(new PaymentGatewayResult(true, PaymentStatus::Pending, 'direct-ref', null, []));
        $view = app(StartCheckout::class)->execute(new StartCheckoutData($user->id, $empresa->id, PaymentMethod::REF));
        $this->assertNotNull($view->paymentId);
        $this->assertSame('appypay', PagamentoOnline::findOrFail($view->paymentId)->provider);
        Http::assertNothingSent();
    }

    public function test_expired_charge_can_be_retried_without_creating_another_proforma(): void
    {
        [$user,$empresa] = $this->tenant();
        $sub = $this->pending($empresa);
        $this->billingFake();
        $view = app(StartCheckout::class)->execute(new StartCheckoutData($user->id, $empresa->id, PaymentMethod::GPO, '923456789'));
        $payment = PagamentoOnline::findOrFail($view->paymentId);
        $this->chargeState = 'expirado';
        app(CobrarPlanoPelaCentral::class)->reconcile($payment);
        $this->assertSame('expired', $payment->fresh()->status);
        $this->assertNull($sub->fresh()->activated_at);
        $this->chargeState = 'pendente';
        $again = app(StartCheckout::class)->execute(new StartCheckoutData($user->id, $empresa->id, PaymentMethod::REF));
        $this->assertSame($view->paymentId, $again->paymentId);
        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertCount(1, Http::recorded(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/facturas')));
    }
}
