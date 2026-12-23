<?php

namespace Tests\Feature;

use App\Application\Customer\Exceptions\PortalWhatsAppException;
use App\Application\Customer\Services\PortalWhatsAppService;
use App\Application\Integracoes\Services\MetaWhatsAppManagementService;
use App\Livewire\Empresa\EmpresaIntegracoes;
use App\Livewire\Empresa\WhatsAppReview;
use App\Models\ActivatedModule;
use App\Models\ClientePortal;
use App\Models\Customer;
use App\Models\Empresa;
use App\Models\EmpresaIntegracao;
use App\Models\Subscricao;
use App\Services\EffectiveModuleResolver;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Feature\Processo\ProcessoTestFixtures;
use Tests\TestCase;

class WhatsAppReviewTest extends TestCase
{
    use DatabaseTransactions;
    use ProcessoTestFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array']);
        Http::preventStrayRequests();
    }

    private function fixture(bool $authorized = true): array
    {
        [$user, $empresa] = $this->createTenant('META-'.bin2hex(random_bytes(3)));
        if ($authorized) {
            $this->grantTenantPermissions($user, ['empresas.update']);
        }
        $this->signInTenant($user);
        $integration = new EmpresaIntegracao([
            'empresa_id' => $empresa->id, 'tipo' => 'whatsapp', 'provedor' => 'meta_whatsapp', 'estado' => 'activo',
            'config' => ['ambiente' => 'teste', 'graph_version' => 'v27.0', 'default_language' => 'pt_PT', 'portal_access_template' => 'portal_access_review'],
        ]);
        $integration->setCredentials(['access_token' => 'fictional-secret-never-render', 'phone_number_id' => '123456', 'business_account_id' => '654321']);
        $integration->saveQuietly();

        return [$user, $empresa, $integration];
    }

    private function portalTemplate(array $overrides = []): array
    {
        return array_merge(['id' => '900001', 'name' => 'portal_access_review', 'language' => 'pt_PT', 'status' => 'APPROVED',
            'category' => 'AUTHENTICATION', 'parameter_format' => 'POSITIONAL',
            'components' => [['type' => 'BODY', 'text' => '{{1}} é o seu código de verificação.'],
                ['type' => 'BUTTONS', 'buttons' => [['type' => 'URL', 'url' => 'https://www.whatsapp.com/otp/code/?otp_type=COPY_CODE&code=otp{{1}}']]]]], $overrides);
    }

    private function fakeChannel(string $sender = '+15550000001', string $templateStatus = 'APPROVED'): void
    {
        Http::fake([
            'graph.facebook.com/v27.0/654321/phone_numbers*' => Http::response(['data' => [['id' => '123456', 'display_phone_number' => $sender, 'platform_type' => 'CLOUD_API']]]),
            'graph.facebook.com/v27.0/654321/subscribed_apps*' => Http::response(['data' => [['whatsapp_business_api_data' => ['id' => '777777']]]]),
            'graph.facebook.com/v27.0/654321/message_templates*' => Http::response(['data' => [['id' => '900002', 'name' => 'hello_world', 'language' => 'en_US', 'status' => $templateStatus]]]),
            'graph.facebook.com/v27.0/123456/messages' => Http::response(['messages' => [['id' => 'wamid.fictional.review']]]),
        ]);
    }

    public function test_admin_creates_authentication_template_with_preset_body_and_copy_code_and_confirms_by_get(): void
    {
        [$user, $empresa] = $this->fixture();
        Http::fake(fn ($request) => $request->method() === 'POST'
            ? Http::response(['id' => '900001', 'status' => 'PENDING', 'category' => 'AUTHENTICATION'])
            : Http::response(['data' => [$this->portalTemplate(['status' => 'PENDING', 'category' => 'AUTHENTICATION'])]]));
        Livewire::test(WhatsAppReview::class)->set('name', 'portal_access_review')->set('language', 'pt_PT')
            ->call('createTemplate')->assertSet('created.status', 'PENDING')->assertSet('created.category', 'AUTHENTICATION')
            ->assertSee('PENDING')->assertDontSee('fictional-secret-never-render')
            ->call('createTemplate')->call('listTemplates')->assertSet('templates.0.name', 'portal_access_review');
        Http::assertSentCount(2);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && $r->url() === 'https://graph.facebook.com/v27.0/654321/message_templates'
            && $r->hasHeader('Authorization', 'Bearer fictional-secret-never-render')
            && $r['category'] === 'AUTHENTICATION'
            && $r['components'] === [
                ['type' => 'BODY', 'add_security_recommendation' => true],
                ['type' => 'BUTTONS', 'buttons' => [['type' => 'OTP', 'otp_type' => 'COPY_CODE']]],
            ]);
        Http::assertSent(fn ($r) => $r->method() === 'GET' && $r['name'] === 'portal_access_review');
    }

    public function test_meta_rejection_reason_is_visible_without_enabling_send(): void
    {
        $this->fixture();
        Http::fake(['graph.facebook.com/*' => Http::response(['data' => [$this->portalTemplate([
            'status' => 'REJECTED', 'rejected_reason' => 'INCORRECT_CATEGORY',
        ])]])]);
        Livewire::test(WhatsAppReview::class)->call('listTemplates')->assertSee('REJECTED')->assertSee('INCORRECT_CATEGORY')
            ->call('validatePortalTemplate')->assertSee('não está APPROVED');
        self::assertCount(0, Http::recorded(fn ($request) => $request->method() === 'POST'));
    }

    public function test_non_admin_cannot_mount_or_call_backend(): void
    {
        [$user, $empresa] = $this->fixture(false);
        Livewire::test(WhatsAppReview::class)->assertForbidden();
        $this->expectException(AuthorizationException::class);
        try {
            app(MetaWhatsAppManagementService::class)->createTemplate($user, $empresa, 'portal_access_review', 'pt_PT');
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_company_switch_rejects_old_component_and_never_uses_other_company_credentials(): void
    {
        [$userA, $empresaA] = $this->fixture();
        $component = Livewire::test(WhatsAppReview::class);
        [$userB, $empresaB] = $this->fixture();
        $component->call('listTemplates')->assertForbidden();
        $this->expectException(AuthorizationException::class);
        try {
            app(MetaWhatsAppManagementService::class)->templates($userB, $empresaA);
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_portal_model_requires_exact_language_approval_and_otp_body_and_button(): void
    {
        [$user, $empresa] = $this->fixture();
        Http::fake(['graph.facebook.com/*' => Http::response(['data' => [$this->portalTemplate()]])]);
        $result = app(MetaWhatsAppManagementService::class)->validatePortalTemplate($user, $empresa);
        self::assertSame('pt_PT', $result['language']);
        self::assertSame('APPROVED', $result['status']);
    }

    public function test_pending_template_is_visible_and_cannot_be_validated_for_portal(): void
    {
        $this->fixture();
        Http::fake(['graph.facebook.com/*' => Http::response(['data' => [$this->portalTemplate(['status' => 'PENDING'])]])]);
        Livewire::test(WhatsAppReview::class)->call('validatePortalTemplate')->assertSee('PENDING')->assertSee('não está APPROVED');
    }

    public function test_legacy_link_template_cannot_be_selected_for_new_otp_flow(): void
    {
        $this->fixture();
        Http::fake(['graph.facebook.com/*' => Http::response(['data' => [$this->portalTemplate([
            'category' => 'UTILITY', 'components' => [['type' => 'BODY', 'text' => MetaWhatsAppManagementService::BODY]],
        ])]])]);
        Livewire::test(WhatsAppReview::class)->call('validatePortalTemplate')->assertSee('Não seleccione o antigo modelo de link');
        self::assertCount(0, Http::recorded(fn ($request) => $request->method() === 'POST'));
    }

    public function test_wrong_parameter_order_or_dynamic_button_is_rejected(): void
    {
        $this->fixture();
        foreach ([
            [['type' => 'BODY', 'text' => 'Utilizador {{2}}, empresa {{1}}, link {{3}}']],
            [['type' => 'BODY', 'text' => MetaWhatsAppManagementService::BODY], ['type' => 'BUTTONS', 'buttons' => [['type' => 'URL', 'url' => 'https://example.com/{{1}}']]]],
        ] as $components) {
            Http::fake(['graph.facebook.com/*' => Http::response(['data' => [$this->portalTemplate(compact('components'))]])]);
            Livewire::test(WhatsAppReview::class)->call('validatePortalTemplate')->assertSee('Copiar código');
        }
    }

    public function test_channel_test_uses_approved_hello_world_once_and_separates_acceptance_from_delivery(): void
    {
        $this->fixture();
        $this->fakeChannel();
        Livewire::test(WhatsAppReview::class)->set('recipient', '+15550000002')->set('verifiedRecipient', true)
            ->call('sendChannelTest')->assertSet('messageId', 'wamid.fictional.review')->assertSet('recipient', '')
            ->assertSee('não gera acesso ao portal')->assertSee('não comprova entrega')
            ->set('recipient', '+15550000002')->set('verifiedRecipient', true)->call('sendChannelTest');
        Http::assertSent(fn ($r) => $r->method() === 'POST' && $r['to'] === '15550000002'
            && $r['template'] === ['name' => 'hello_world', 'language' => ['code' => 'en_US']]);
        self::assertCount(1, Http::recorded(fn ($r) => $r->method() === 'POST'));
    }

    public function test_channel_requires_user_confirmation_and_different_sender(): void
    {
        $this->fixture();
        $this->fakeChannel();
        Livewire::test(WhatsAppReview::class)->set('recipient', '+15550000001')->call('sendChannelTest')->assertHasErrors('verifiedRecipient');
        Http::assertNothingSent();
        Livewire::test(WhatsAppReview::class)->set('recipient', '+15550000001')->set('verifiedRecipient', true)
            ->call('sendChannelTest')->assertSee('diferente do remetente');
        self::assertCount(0, Http::recorded(fn ($r) => $r->method() === 'POST'));
    }

    public function test_unapproved_hello_world_does_not_send(): void
    {
        $this->fixture();
        $this->fakeChannel(templateStatus: 'PENDING');
        Livewire::test(WhatsAppReview::class)->set('recipient', '+15550000002')->set('verifiedRecipient', true)
            ->call('sendChannelTest')->assertSee('Nenhuma mensagem foi enviada');
        self::assertCount(0, Http::recorded(fn ($r) => $r->method() === 'POST'));
    }

    public function test_meta_error_does_not_expose_raw_response_token_or_link(): void
    {
        $this->fixture();
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['code' => 190, 'message' => 'fictional-secret-never-render https://secret.example/token']], 400)]);
        Livewire::test(WhatsAppReview::class)->call('listTemplates')->assertSee('código 190')
            ->assertDontSee('fictional-secret-never-render')->assertDontSee('secret.example');
    }

    public function test_missing_connection_is_reported_without_other_company_fallback(): void
    {
        $this->fixture();
        [$user] = $this->createTenant('EMPTY-'.bin2hex(random_bytes(3)));
        $this->grantTenantPermissions($user, ['empresas.update']);
        $this->signInTenant($user);
        Livewire::test(WhatsAppReview::class)->call('listTemplates')->assertSee('Configure a ligação');
        Http::assertNothingSent();
    }

    public function test_demo_preparation_is_local_idempotent_and_does_not_generate_access_or_send(): void
    {
        [$user] = $this->fixture();
        $portalCount = ClientePortal::count();
        $existingCompany = Empresa::where('NIF', 'DEMO-META-2026')->first();
        $existingPhone = $existingCompany
            ? (new Customer)->newQueryWithoutScopes()->where('empresa_id', $existingCompany->id)->where('CustomerID', 'DEMO-META-IMPORTADOR')->value('Telephone')
            : null;
        $this->artisan('whatsapp:prepare-review', ['administrator' => $user->email])->assertSuccessful();
        $this->artisan('whatsapp:prepare-review', ['administrator' => $user->email])->assertSuccessful();
        $empresa = Empresa::where('NIF', 'DEMO-META-2026')->sole();
        $customer = (new Customer)->newQueryWithoutScopes()->where('empresa_id', $empresa->id)->sole();
        self::assertSame($existingPhone ?? '', $customer->Telephone);
        self::assertSame('Importador Fictício — Demonstração Meta', $customer->CompanyName);
        self::assertContains(app(EffectiveModuleResolver::class)->moduleId('clientes'), app(EffectiveModuleResolver::class)->ids($empresa->id));
        self::assertSame($portalCount, ClientePortal::count());
        Http::assertNothingSent();
    }

    public function test_demo_preparation_renews_expired_demo_without_duplicates_and_preserves_revocations(): void
    {
        [$user] = $this->fixture();
        $portalCount = ClientePortal::count();
        $this->artisan('whatsapp:prepare-review', ['administrator' => $user->email])->assertSuccessful();
        $empresa = Empresa::where('NIF', 'DEMO-META-2026')->sole();
        $moduleId = app(EffectiveModuleResolver::class)->moduleId('clientes');
        $subscription = Subscricao::withoutGlobalScopes()->where('empresa_id', $empresa->id)
            ->where('referencia_pagamento', 'DEMO-META-LOCAL')->sole();
        $activation = ActivatedModule::where('empresa_id', $empresa->id)
            ->where('subscricao_id', $subscription->id)->where('module_id', $moduleId)->sole();
        try {
            $this->travelTo(now()->addDays(2));
            self::assertNotContains($moduleId, app(EffectiveModuleResolver::class)->ids($empresa->id));
            $this->artisan('whatsapp:prepare-review', ['administrator' => $user->email])->assertSuccessful();
            self::assertContains($moduleId, app(EffectiveModuleResolver::class)->ids($empresa->id));
            self::assertSame(now()->addDay()->toDateTimeString(), $subscription->fresh()->data_expiracao->toDateTimeString());
            self::assertTrue($activation->fresh()->data_expiracao->equalTo($subscription->fresh()->data_expiracao));
            self::assertFalse($subscription->fresh()->renovacao_automatica);
            self::assertSame(1, Subscricao::withoutGlobalScopes()->where('empresa_id', $empresa->id)
                ->where('referencia_pagamento', 'DEMO-META-LOCAL')->count());
            self::assertSame(1, ActivatedModule::where('empresa_id', $empresa->id)
                ->where('subscricao_id', $subscription->id)->where('module_id', $moduleId)->count());

            $activation->forceFill(['active' => false])->save();
            $this->travelTo(now()->addDays(2));
            $this->artisan('whatsapp:prepare-review', ['administrator' => $user->email])->assertSuccessful();
            self::assertFalse($activation->fresh()->active);
            self::assertNotContains($moduleId, app(EffectiveModuleResolver::class)->ids($empresa->id));
            self::assertSame($portalCount, ClientePortal::count());
            Http::assertNothingSent();
        } finally {
            $this->travelBack();
        }
    }

    public function test_demo_preparation_refuses_production(): void
    {
        [$user] = $this->fixture();
        $companyCount = Empresa::count();
        $this->app->detectEnvironment(fn () => 'production');
        $this->artisan('whatsapp:prepare-review', ['administrator' => $user->email])->assertFailed();
        self::assertSame($companyCount, Empresa::count());
    }

    public function test_portal_message_refuses_http_link_before_any_api_call(): void
    {
        [, $empresa] = $this->fixture();
        $this->expectException(PortalWhatsAppException::class);
        try {
            app(PortalWhatsAppService::class)->send($empresa->id, '15550000002', 'access_link', [
                'Empresa Fictícia', 'importador.demo@example.com', 'http://localhost/portal-cliente/Definir-Senha/ficticio',
            ]);
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_refreshing_only_token_preserves_company_phone_ids_and_clears_form_secret(): void
    {
        [, , $integration] = $this->fixture();
        Livewire::test(EmpresaIntegracoes::class)
            ->call('openConfigure', 'whatsapp', 'meta_whatsapp')
            ->set('form.credentials.access_token', 'fictional-refreshed-token')
            ->set('form.credentials.phone_number_id', '')
            ->set('form.credentials.business_account_id', '')
            ->call('save')->assertHasNoErrors()->assertSet('form.credentials', []);
        self::assertSame('fictional-refreshed-token', $integration->fresh()->credentials()['access_token']);
        self::assertSame('123456', $integration->fresh()->credentials()['phone_number_id']);
        self::assertSame('654321', $integration->fresh()->credentials()['business_account_id']);
        Http::assertNothingSent();
    }
}
