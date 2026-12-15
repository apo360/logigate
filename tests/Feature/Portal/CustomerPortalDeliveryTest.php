<?php

namespace Tests\Feature\Portal;

use App\Application\Customer\Actions\CriarCredenciaisClientePortalAction;
use App\Application\Customer\Actions\RedefinirCredenciaisClientePortalAction;
use App\Application\Customer\Services\CustomerPortalDeliveryService;
use App\Application\Customer\Services\PortalAccessLinkService;
use App\Application\Customer\Services\PortalAccessOtpService;
use App\Application\Customer\Services\PortalWhatsAppService;
use App\Jobs\SendPortalAccessWhatsApp;
use App\Livewire\Customers\PortalCredenciaModal;
use App\Mail\ClientePortalCredentialsMail;
use App\Models\ClientePortal;
use App\Models\EmpresaIntegracao;
use App\Models\PortalAccessNotification;
use App\Support\CompanyRbac;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Processo\ProcessoTestFixtures;
use Tests\TestCase;

class CustomerPortalDeliveryTest extends TestCase
{
    use DatabaseTransactions;
    use ProcessoTestFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array', 'mail.default' => 'smtp', 'mail.mailers.smtp.transport' => 'smtp',
            'portal-access.queue_connection' => 'database', 'portal-access.expire_minutes' => 60,
            'app.url' => 'https://portal.example.test', 'portal-access.public_url' => null]);
        Mail::fake();
        Queue::fake();
        Http::preventStrayRequests();
    }

    private function fixture(): array
    {
        [$user, $empresa] = $this->createTenant('ACCESS-'.bin2hex(random_bytes(3)));
        $customer = $this->createCustomer($empresa, $user, 'ACCESS-'.bin2hex(random_bytes(3)));
        $this->grantTenantPermissions($user, ['customers.manage_portal_credentials']);
        $this->signInTenant($user);
        $integration = new EmpresaIntegracao([
            'empresa_id' => $empresa->id, 'tipo' => 'whatsapp', 'provedor' => 'meta_whatsapp', 'estado' => 'activo',
            'config' => ['default_language' => 'pt_PT', 'graph_version' => 'v27.0', 'portal_access_template' => 'portal_secure_access'],
        ]);
        $integration->setCredentials(['access_token' => 'fictional-token', 'phone_number_id' => '123456']);
        $integration->saveQuietly();

        return compact('user', 'empresa', 'customer', 'integration');
    }

    private function createAccess(array $f, bool $legacy = false): array
    {
        $dto = app(CriarCredenciaisClientePortalAction::class)->execute($f['customer']->id);
        $row = PortalAccessNotification::query()->findOrFail($dto->notificationId);
        if ($legacy) {
            $row->forceFill(['auth_method' => 'link', 'expires_at' => now()->addMinutes(60)->startOfSecond()]);
            $row->token_hash = hash('sha256', app(PortalAccessLinkService::class)->token($row));
            $row->save();
        }
        $portal = ClientePortal::query()->findOrFail($row->cliente_portal_id);

        return [$dto, $row, $portal];
    }

    private function runJob(PortalAccessNotification $row): void
    {
        (new SendPortalAccessWhatsApp($row->id, $row->attempt))->handle(app(PortalAccessLinkService::class), app(PortalWhatsAppService::class));
    }

    public function test_modal_polls_accepted_message_then_shows_confirmed_delivery_or_failure_with_same_wamid(): void
    {
        $f = $this->fixture();
        [, $row] = $this->createAccess($f);
        $row->forceFill(['status' => 'accepted', 'accepted_at' => now(), 'provider_message_id' => 'wamid.fictional.delivery'])->save();
        $component = Livewire::test(PortalCredenciaModal::class)->call('openModal', $f['customer']->id)
            ->assertViewHas('pollDelivery', true)->assertSee('entrega ainda não confirmada')->assertSee('wamid.fictional.delivery');
        $row->forceFill(['whatsapp_delivery_status' => 'delivered'])->save();
        $component->call('refreshDelivery')->assertViewHas('pollDelivery', false)->assertSee('confirmou a entrega');
        // Separate provider result fixture, without issuing another message POST.
        $row->forceFill(['whatsapp_delivery_status' => 'failed'])->save();
        $component->call('refreshDelivery')->assertViewHas('deliveryFailed', true)->assertSee('falha na entrega')->assertSee('wamid.fictional.delivery');
        Http::assertNothingSent();
    }

    public function test_public_portal_url_can_use_https_without_changing_local_admin_url(): void
    {
        $f = $this->fixture();
        [, $row] = $this->createAccess($f);
        config(['app.url' => 'http://127.0.0.1:8000', 'portal-access.public_url' => 'https://demo.example.test']);
        $url = app(PortalAccessLinkService::class)->url($row);
        self::assertSame('https://demo.example.test/portal-cliente/Validar-Codigo', $url);
        self::assertSame('http://127.0.0.1:8000', config('app.url'));
        self::assertStringNotContainsString('#token=', $url);
    }

    private function acceptMeta(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.fictional']]])]);
    }

    public function test_otp_verification_then_password_requires_same_session_and_consumes_both_once(): void
    {
        $f = $this->fixture();
        [, $row, $portal] = $this->createAccess($f);
        $otp = app(PortalAccessOtpService::class);
        $code = $otp->code($row);
        self::assertMatchesRegularExpression('/^[0-9]{8}$/', $code);
        self::assertStringNotContainsString($code, serialize(new SendPortalAccessWhatsApp($row->id, 1)));
        self::assertStringNotContainsString('otp_hash', $row->toJson());
        self::assertFalse(app(PortalAccessLinkService::class)->consume($row->id, app(PortalAccessLinkService::class)->token($row), 'ImporterSafe123!'));
        $this->get(route('cliente.portal.password.setup', $row->id))->assertStatus(410);
        $this->post(route('cliente.portal.otp.password'), ['password' => 'ImporterSafe123!', 'password_confirmation' => 'ImporterSafe123!'])->assertStatus(410);
        $this->get(route('cliente.portal.otp'))->assertOk()->assertSee('Validar código WhatsApp')->assertHeader('Cache-Control', 'no-store, private');
        $this->post(route('cliente.portal.otp.verify'), ['username' => $portal->username, 'code' => $code])->assertRedirect(route('cliente.portal.otp'));
        self::assertNotNull($row->fresh()->otp_verified_at);
        self::assertNull($otp->verify($portal->username, $code));
        $grant = session('portal_otp_setup');
        $this->get(route('cliente.portal.otp'))->assertOk()->assertSee('Defina a sua senha')->assertDontSee($code)->assertDontSee($grant['token']);
        $this->post(route('cliente.portal.otp.password'), ['password' => 'short', 'password_confirmation' => 'short'])
            ->assertStatus(422)->assertDontSee('value="short"', false);
        self::assertNull($row->fresh()->consumed_at);
        $this->post(route('cliente.portal.otp.password'), ['password' => 'ImporterSafe123!', 'password_confirmation' => 'ImporterSafe123!'])
            ->assertRedirect(route('cliente.portal.login'));
        self::assertTrue(Hash::check('ImporterSafe123!', $portal->fresh()->password));
        self::assertNotNull($row->fresh()->consumed_at);
        self::assertNull($otp->granted($grant));
        self::assertFalse($otp->consume($grant, 'AnotherSafe123!'));
        self::assertFalse(session()->has('portal_otp_setup'));
        foreach (['password', 'password_confirmation', 'code', 'token'] as $secret) {
            self::assertFalse(session()->has('_old_input.'.$secret));
        }
        $this->post(route('cliente.portal.login.submit'), ['login' => $portal->username, 'password' => 'ImporterSafe123!'])
            ->assertRedirect(route('cliente.portal.dashboard'));
    }

    public function test_wrong_codes_lock_after_five_attempts_without_changing_password(): void
    {
        $f = $this->fixture();
        [, $row, $portal] = $this->createAccess($f);
        $otp = app(PortalAccessOtpService::class);
        $hash = $portal->getRawOriginal('password');
        $correct = $otp->code($row);
        $wrong = $correct === '00000000' ? '00000001' : '00000000';
        for ($i = 0; $i < 5; $i++) {
            self::assertNull($otp->verify($portal->username, $wrong));
        }
        self::assertSame(5, $row->fresh()->otp_failures);
        self::assertNull($otp->verify($portal->username, $correct));
        self::assertSame($hash, $portal->fresh()->getRawOriginal('password'));
        self::assertNull($otp->verify('unknown-fictitious-importer', $correct));
        $this->post(route('cliente.portal.otp.verify'), ['username' => $portal->username, 'code' => $correct])->assertStatus(422)->assertDontSee($correct);
        Http::assertNothingSent();
    }

    public function test_expired_otp_and_expired_password_grant_are_rejected(): void
    {
        $f = $this->fixture();
        [, $row, $portal] = $this->createAccess($f);
        $otp = app(PortalAccessOtpService::class);
        $code = $otp->code($row);
        $this->travelTo($row->expires_at);
        try {
            self::assertNull($otp->verify($portal->username, $code));
        } finally {
            $this->travelBack();
        }
        $grant = $otp->verify($portal->username, $code);
        self::assertNotNull($grant);
        $this->travel(11)->minutes();
        try {
            self::assertNull($otp->granted($grant));
            self::assertFalse($otp->consume($grant, 'ImporterSafe123!'));
        } finally {
            $this->travelBack();
        }
    }

    public function test_code_and_grant_are_bound_to_portal_company_and_reset_version(): void
    {
        $a = $this->fixture();
        [, $rowA, $portalA] = $this->createAccess($a);
        $otp = app(PortalAccessOtpService::class);
        $codeA = $otp->code($rowA);
        $b = $this->fixture();
        [, $rowB, $portalB] = $this->createAccess($b);
        self::assertNull($otp->verify($portalB->username, $codeA));
        $grantA = $otp->verify($portalA->username, $codeA);
        self::assertNotNull($grantA);
        self::assertNull($otp->granted(['id' => $rowB->id, 'token' => $grantA['token']]));
        $this->signInTenant($a['user']);
        app(RedefinirCredenciaisClientePortalAction::class)->execute($a['customer']->id);
        self::assertNull($otp->granted($grantA));
        self::assertNull($otp->verify($portalA->username, $codeA));
        self::assertFalse($otp->consume($grantA, 'ImporterSafe123!'));
    }

    public function test_expired_accepted_otp_can_be_renewed_explicitly_without_reset_and_stale_jobs_skip(): void
    {
        $f = $this->fixture();
        [$dto, $row, $portal] = $this->createAccess($f);
        $otp = app(PortalAccessOtpService::class);
        $old = $otp->code($row);
        $hash = $portal->getRawOriginal('password');
        $this->acceptMeta();
        $this->runJob($row);
        $this->travel(11)->minutes();
        try {
            Livewire::test(PortalCredenciaModal::class)->call('openModal', $f['customer']->id)->assertViewHas('canRetryWhatsapp', true)->call('sendWhatsapp');
            $fresh = $row->fresh();
            self::assertSame('queued', $fresh->status);
            self::assertSame(2, $fresh->otp_generation);
            self::assertSame(2, $fresh->attempt);
            self::assertNull($fresh->provider_message_id);
            self::assertNull($otp->verify($portal->username, $old));
            self::assertSame($hash, $portal->fresh()->getRawOriginal('password'));
            $this->runJob($row);
            Http::assertSentCount(1);
            $this->runJob($fresh);
            Http::assertSentCount(2);
            self::assertNotNull($otp->verify($portal->username, $otp->code($fresh)));
        } finally {
            $this->travelBack();
        }
    }

    public function test_retry_of_definitive_failure_keeps_unexpired_code_without_exposing_it(): void
    {
        $f = $this->fixture();
        [$dto, $row] = $this->createAccess($f);
        $code = app(PortalAccessOtpService::class)->code($row);
        $row->forceFill(['status' => 'failed', 'failure_code' => 'provider'])->save();
        app(CustomerPortalDeliveryService::class)->sendWhatsapp($f['customer']->id, $dto->toArray(), $f['empresa']->id);
        self::assertSame($code, app(PortalAccessOtpService::class)->code($row->fresh()));
        Livewire::test(PortalCredenciaModal::class)->call('openModal', $f['customer']->id)->assertDontSee($code);
        Mail::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_otp_verification_route_is_rate_limited_and_does_not_flash_code(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post(route('cliente.portal.otp.verify'), ['username' => 'fictional-unknown', 'code' => '87654321'])->assertStatus(422);
        }
        $this->post(route('cliente.portal.otp.verify'), ['username' => 'fictional-unknown', 'code' => '87654321'])->assertStatus(429);
        self::assertFalse(session()->has('_old_input.code'));
    }

    public function test_verification_cancels_pending_retry_without_revoking_password_setup(): void
    {
        $f = $this->fixture();
        [, $row, $portal] = $this->createAccess($f);
        $otp = app(PortalAccessOtpService::class);
        $grant = $otp->verify($portal->username, $otp->code($row));
        self::assertNotNull($grant);
        $this->runJob($row);
        self::assertSame('cancelled', $row->fresh()->status);
        self::assertNotNull($otp->granted($grant));
        self::assertTrue($otp->consume($grant, 'ImporterSafe123!'));
        Http::assertNothingSent();
    }

    public function test_locked_code_can_be_reissued_without_password_reset_and_active_grant_blocks_resend(): void
    {
        $f = $this->fixture();
        [$dto, $row, $portal] = $this->createAccess($f);
        $otp = app(PortalAccessOtpService::class);
        $row->forceFill(['status' => 'accepted', 'otp_failures' => 5])->save();
        $old = $otp->code($row);
        app(CustomerPortalDeliveryService::class)->sendWhatsapp($f['customer']->id, $dto->toArray(), $f['empresa']->id);
        $row->refresh();
        self::assertSame(0, $row->otp_failures);
        self::assertSame(2, $row->otp_generation);
        self::assertNull($otp->verify($portal->username, $old));
        $grant = $otp->verify($portal->username, $otp->code($row));
        self::assertNotNull($grant);
        // A verified code is consumed even if the password authorization is still active.
        Livewire::test(PortalCredenciaModal::class)->call('openModal', $f['customer']->id)->assertViewHas('canRetryWhatsapp', false);
        $this->expectExceptionMessage('já não está disponível');
        app(CustomerPortalDeliveryService::class)->sendWhatsapp($f['customer']->id, $dto->toArray(), $f['empresa']->id);
    }

    public function test_expired_setup_authorization_can_renew_cancelled_send_without_resetting_password(): void
    {
        $f = $this->fixture();
        [, $row, $portal] = $this->createAccess($f);
        $otp = app(PortalAccessOtpService::class);
        $grant = $otp->verify($portal->username, $otp->code($row));
        $hash = $portal->getRawOriginal('password');
        $this->runJob($row);
        $this->travel(11)->minutes();
        try {
            Livewire::test(PortalCredenciaModal::class)->call('openModal', $f['customer']->id)->assertViewHas('canRetryWhatsapp', true)->call('sendWhatsapp');
            self::assertSame('queued', $row->fresh()->status);
            self::assertNull($row->fresh()->otp_verified_at);
            self::assertNull($otp->granted($grant));
            self::assertSame($hash, $portal->fresh()->getRawOriginal('password'));
        } finally {
            $this->travelBack();
        }
    }

    public function test_generation_queues_after_commit_without_password_or_link_in_job(): void
    {
        $f = $this->fixture();
        [$dto, $row, $portal] = $this->createAccess($f);
        self::assertNull($dto->password);
        self::assertSame('queued', $row->status);
        Queue::assertPushed(SendPortalAccessWhatsApp::class, fn ($job) => $job->notificationId === $row->id && $job->afterCommit === true);
        $payload = serialize(new SendPortalAccessWhatsApp($row->id, $row->attempt));
        self::assertStringNotContainsString($portal->getRawOriginal('password'), $payload);
        self::assertStringNotContainsString(app(PortalAccessLinkService::class)->token($row), $payload);
        self::assertStringNotContainsString($f['customer']->Telephone, $payload);
        self::assertStringNotContainsString('http', $payload);
        Http::assertNothingSent();
    }

    public function test_message_contains_only_otp_in_body_and_copy_code_button(): void
    {
        $f = $this->fixture();
        [, $row, $portal] = $this->createAccess($f);
        $this->acceptMeta();
        $this->runJob($row);
        self::assertSame('accepted', $row->fresh()->status);
        self::assertSame('wamid.fictional', $row->fresh()->provider_message_id);
        Http::assertSent(fn ($request) => $request['to'] === '244900000000'
            && $request['template']['name'] === 'portal_secure_access'
            && $request['template']['components'] === [
                ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => app(PortalAccessOtpService::class)->code($row)]]],
                ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => app(PortalAccessOtpService::class)->code($row)]]],
            ]
            && ! str_contains($request->body(), $portal->getRawOriginal('password')));
        Mail::assertNothingSent();
    }

    public function test_duplicate_jobs_and_retries_after_acceptance_do_not_send_again(): void
    {
        $f = $this->fixture();
        [$dto, $row] = $this->createAccess($f);
        $this->acceptMeta();
        $this->runJob($row);
        $this->runJob($row);
        app(CustomerPortalDeliveryService::class)->sendWhatsapp($f['customer']->id, $dto->toArray(), $f['empresa']->id);
        Http::assertSentCount(1);
        Queue::assertPushed(SendPortalAccessWhatsApp::class, 1);
    }

    public function test_rollback_does_not_queue_or_persist_credentials(): void
    {
        $f = $this->fixture();
        DB::beginTransaction();
        [$dto] = $this->createAccess($f);
        Queue::assertNothingPushed();
        DB::rollBack();
        self::assertFalse(PortalAccessNotification::query()->whereKey($dto->notificationId)->exists());
        self::assertFalse(ClientePortal::query()->where('customer_id', $f['customer']->id)->exists());
        Queue::assertNothingPushed();
    }

    public function test_reset_supersedes_old_link_and_queued_job(): void
    {
        $f = $this->fixture();
        [, $old, $portal] = $this->createAccess($f);
        $oldToken = app(PortalAccessLinkService::class)->token($old);
        $dto = app(RedefinirCredenciaisClientePortalAction::class)->execute($f['customer']->id);
        self::assertNull($dto->password);
        self::assertSame('superseded', $old->fresh()->status);
        self::assertSame('reset', PortalAccessNotification::query()->findOrFail($dto->notificationId)->operation);
        self::assertSame($portal->id, PortalAccessNotification::query()->findOrFail($dto->notificationId)->cliente_portal_id);
        self::assertFalse(app(PortalAccessLinkService::class)->valid($old->fresh(), $oldToken));
        $this->runJob($old);
        Http::assertNothingSent();
        Queue::assertPushed(SendPortalAccessWhatsApp::class, 2);
    }

    public function test_missing_number_preserves_operation_and_can_retry_without_reset(): void
    {
        $f = $this->fixture();
        $f['customer']->forceFill(['Telephone' => null])->saveQuietly();
        [$dto, $row, $portal] = $this->createAccess($f);
        self::assertSame('missing_number', $row->status);
        Queue::assertNothingPushed();
        $hash = $portal->getRawOriginal('password');
        Livewire::test(PortalCredenciaModal::class)->call('openModal', $f['customer']->id)
            ->assertSee('falta um número WhatsApp válido');
        $f['customer']->forceFill(['Telephone' => '+244 923000000'])->saveQuietly();
        app(CustomerPortalDeliveryService::class)->sendWhatsapp($f['customer']->id, $dto->toArray(), $f['empresa']->id);
        self::assertSame('queued', $row->fresh()->status);
        self::assertSame(2, $row->fresh()->attempt);
        self::assertSame($hash, $portal->fresh()->getRawOriginal('password'));
        Queue::assertPushed(SendPortalAccessWhatsApp::class, 1);
    }

    public function test_provider_failure_is_visible_and_manual_retry_keeps_credentials(): void
    {
        $f = $this->fixture();
        [$dto, $row, $portal] = $this->createAccess($f);
        Http::fake(['graph.facebook.com/*' => Http::sequence()->push(['error' => ['message' => 'secret-response-not-for-ui']], 400)
            ->push(['messages' => [['id' => 'wamid.manual-retry']]])]);
        $this->runJob($row);
        self::assertSame('failed', $row->fresh()->status);
        $hash = $portal->getRawOriginal('password');
        Livewire::test(PortalCredenciaModal::class)->call('openModal', $f['customer']->id)
            ->assertSee('envio WhatsApp falhou')->assertDontSee('secret-response-not-for-ui')->call('sendWhatsapp');
        self::assertSame($hash, $portal->fresh()->getRawOriginal('password'));
        self::assertSame('queued', $row->fresh()->status);
        // A redelivery of attempt 1 must not claim manual attempt 2.
        $this->runJob($row);
        self::assertSame('queued', $row->fresh()->status);
        $this->runJob($row->fresh());
        self::assertSame('accepted', $row->fresh()->status);
        Http::assertSentCount(2);
    }

    public function test_ambiguous_result_is_not_automatically_or_manually_retried(): void
    {
        $f = $this->fixture();
        [$dto, $row] = $this->createAccess($f);
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => 'upstream failure'], 500)]);
        $this->runJob($row);
        self::assertSame('unknown', $row->fresh()->status);
        $this->runJob($row);
        app(CustomerPortalDeliveryService::class)->sendWhatsapp($f['customer']->id, $dto->toArray(), $f['empresa']->id);
        Http::assertSentCount(1);
        Queue::assertPushed(SendPortalAccessWhatsApp::class, 1);
        Livewire::test(PortalCredenciaModal::class)->call('openModal', $f['customer']->id)->assertSee('Resultado WhatsApp incerto');
    }

    public function test_missing_integration_is_a_delivery_failure_not_a_credential_failure(): void
    {
        $f = $this->fixture();
        $f['integration']->forceFill(['estado' => 'inactivo'])->saveQuietly();
        [, $row, $portal] = $this->createAccess($f);
        $this->runJob($row);
        self::assertNotNull($portal->fresh());
        self::assertSame('configuration', $row->fresh()->failure_code);
        self::assertSame('failed', $row->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_queue_failure_does_not_undo_completed_operation(): void
    {
        $f = $this->fixture();
        config(['portal-access.queue_connection' => 'sync']);
        [$dto, $row, $portal] = $this->createAccess($f);
        self::assertNotNull($portal->fresh());
        self::assertSame('failed', $row->fresh()->status);
        self::assertSame('queue', $row->fresh()->failure_code);
        self::assertNull($dto->password);
        Http::assertNothingSent();
    }

    public function test_link_sets_password_once_and_never_flashes_password_or_token(): void
    {
        $f = $this->fixture();
        [, $row, $portal] = $this->createAccess($f, true);
        $token = app(PortalAccessLinkService::class)->token($row);
        $this->get(route('cliente.portal.password.setup', $row->id))->assertOk()->assertDontSee($token)
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->post(route('cliente.portal.password.setup.submit', $row->id), [
            'token' => $token, 'password' => 'ImporterSafe123!', 'password_confirmation' => 'ImporterSafe123!',
        ])->assertRedirect(route('cliente.portal.login'));
        self::assertTrue(Hash::check('ImporterSafe123!', $portal->fresh()->password));
        self::assertNotNull($row->fresh()->consumed_at);
        $this->post(route('cliente.portal.password.setup.submit', $row->id), [
            'token' => $token, 'password' => 'AnotherSafe123!', 'password_confirmation' => 'AnotherSafe123!',
        ])->assertStatus(410);
        self::assertFalse(session()->has('_old_input.password'));
        self::assertFalse(session()->has('_old_input.token'));
        $this->runJob($row);
        Http::assertNothingSent();
    }

    public function test_expired_and_wrong_links_cannot_set_password(): void
    {
        $f = $this->fixture();
        [, $row, $portal] = $this->createAccess($f, true);
        $hash = $portal->getRawOriginal('password');
        $token = app(PortalAccessLinkService::class)->token($row);
        self::assertFalse(app(PortalAccessLinkService::class)->consume($row->id, str_repeat('a', 64), 'ImporterSafe123!'));
        $this->travel(61)->minutes();
        try {
            $this->get(route('cliente.portal.password.setup', $row->id))->assertStatus(410);
            self::assertFalse(app(PortalAccessLinkService::class)->consume($row->id, $token, 'ImporterSafe123!'));
            self::assertSame($hash, $portal->fresh()->getRawOriginal('password'));
        } finally {
            $this->travelBack();
        }
    }

    public function test_password_validation_keeps_one_use_token_out_of_session(): void
    {
        $f = $this->fixture();
        [, $row] = $this->createAccess($f, true);
        $token = app(PortalAccessLinkService::class)->token($row);
        $this->post(route('cliente.portal.password.setup.submit', $row->id), ['token' => $token, 'password' => 'short'])
            ->assertStatus(422)->assertDontSee('value="short"', false);
        self::assertFalse(session()->has('_old_input.token'));
        self::assertNull($row->fresh()->consumed_at);
    }

    public function test_company_boundary_for_retry_and_link_tokens(): void
    {
        $a = $this->fixture();
        [$dtoA, $rowA] = $this->createAccess($a);
        $b = $this->fixture();
        [, $rowB] = $this->createAccess($b);
        self::assertFalse(app(PortalAccessLinkService::class)->consume($rowB->id, app(PortalAccessLinkService::class)->token($rowA), 'ImporterSafe123!'));
        $this->expectException(HttpException::class);
        app(CustomerPortalDeliveryService::class)->sendWhatsapp($a['customer']->id, $dtoA->toArray(), $a['empresa']->id);
    }

    public function test_reset_of_shared_importer_targets_only_dispatchers_company(): void
    {
        $a = $this->fixture();
        [, $rowA, $portalA] = $this->createAccess($a);
        $b = $this->fixture();
        $a['customer']->empresas()->syncWithoutDetaching([$b['empresa']->id]);
        $hashA = $portalA->getRawOriginal('password');
        $created = app(CriarCredenciaisClientePortalAction::class)->execute($a['customer']->id);
        $reset = app(RedefinirCredenciaisClientePortalAction::class)->execute($a['customer']->id);
        $rowB = PortalAccessNotification::query()->findOrFail($reset->notificationId);
        self::assertSame((int) $b['empresa']->id, (int) $rowB->empresa_id);
        self::assertNotSame($rowA->cliente_portal_id, $rowB->cliente_portal_id);
        self::assertSame($hashA, $portalA->fresh()->getRawOriginal('password'));
        self::assertNotSame($created->username, $portalA->username);
    }

    public function test_email_and_copy_use_link_not_password(): void
    {
        $f = $this->fixture();
        [$dto, $row] = $this->createAccess($f);
        $component = Livewire::test(PortalCredenciaModal::class)->call('openModal', $f['customer']->id)
            ->assertDontSee('Password temporária:')->assertSee('Definir senha:')->call('sendEmail')->assertSet('emailSent', true);
        Mail::assertSent(ClientePortalCredentialsMail::class, fn ($mail) => $mail->usesOtp && str_ends_with($mail->activationUrl, '/Validar-Codigo')
            && ! property_exists($mail, 'temporaryPassword'));
        $component->call('closeModal')->assertSet('credentials', null);
    }

    public function test_browser_cannot_replace_notification_identifier(): void
    {
        $f = $this->fixture();
        $this->createAccess($f);
        $component = Livewire::test(PortalCredenciaModal::class)->call('openModal', $f['customer']->id);
        $this->expectException(CannotUpdateLockedPropertyException::class);
        $component->set('credentials.notification_id', 'tampered');
    }

    public function test_existing_modal_generates_and_resets_with_communication_status(): void
    {
        $f = $this->fixture();
        $component = Livewire::test(PortalCredenciaModal::class)->call('openModal', $f['customer']->id)
            ->call('createCredentials')->assertSee('WhatsApp em fila')->assertDontSee('Password temporária:');
        $first = $component->get('credentials.notification_id');
        self::assertNotNull($first);
        $component->call('resetCredentials')->assertSee('WhatsApp em fila');
        self::assertNotSame($first, $component->get('credentials.notification_id'));
        self::assertSame('superseded', PortalAccessNotification::query()->findOrFail($first)->status);
        Queue::assertPushed(SendPortalAccessWhatsApp::class, 2);
    }

    public function test_expired_failed_delivery_gets_new_link_without_resetting_password(): void
    {
        $f = $this->fixture();
        [$dto, $row, $portal] = $this->createAccess($f, true);
        $oldToken = app(PortalAccessLinkService::class)->token($row);
        $hash = $portal->getRawOriginal('password');
        $this->travel(61)->minutes();
        try {
            $this->runJob($row);
            self::assertSame('expired', $row->fresh()->failure_code);
            app(CustomerPortalDeliveryService::class)->sendWhatsapp($f['customer']->id, $dto->toArray(), $f['empresa']->id);
            $fresh = $row->fresh();
            self::assertSame('queued', $fresh->status);
            self::assertTrue($fresh->expires_at->isFuture());
            self::assertFalse(app(PortalAccessLinkService::class)->valid($fresh, $oldToken));
            self::assertTrue(app(PortalAccessLinkService::class)->valid($fresh, app(PortalAccessLinkService::class)->token($fresh)));
            self::assertSame($hash, $portal->fresh()->getRawOriginal('password'));
        } finally {
            $this->travelBack();
        }
    }

    public function test_transport_timeout_does_not_log_raw_exception_or_allow_duplicate(): void
    {
        $f = $this->fixture();
        [$dto, $row] = $this->createAccess($f);
        Log::spy();
        Http::fake(fn () => throw new ConnectionException('sensitive-fictional-request-data'));
        $this->runJob($row);
        self::assertSame('unknown', $row->fresh()->status);
        self::assertSame('transport', $row->fresh()->failure_code);
        self::assertStringNotContainsString('sensitive-fictional-request-data', $row->fresh()->toJson());
        foreach (['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency', 'log'] as $level) {
            Log::shouldNotHaveReceived($level);
        }
        app(CustomerPortalDeliveryService::class)->sendWhatsapp($f['customer']->id, $dto->toArray(), $f['empresa']->id);
        self::assertSame(1, $row->fresh()->attempt);
        Queue::assertPushed(SendPortalAccessWhatsApp::class, 1);
    }

    public function test_worker_interruption_is_marked_unknown_and_redelivery_skips_send(): void
    {
        $f = $this->fixture();
        [, $row] = $this->createAccess($f);
        $row->forceFill(['status' => 'sending'])->save();
        $job = new SendPortalAccessWhatsApp($row->id, 1);
        $job->failed(new \RuntimeException('fictional worker termination'));
        $this->runJob($row);
        self::assertSame('unknown', $row->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_lost_permission_blocks_retry_without_changing_operation(): void
    {
        $f = $this->fixture();
        [$dto, $row] = $this->createAccess($f);
        $f['user']->revokePermissionTo('customers.manage_portal_credentials');
        CompanyRbac::forgetUser($f['user']);
        $this->expectException(AuthorizationException::class);
        app(CustomerPortalDeliveryService::class)->sendWhatsapp($f['customer']->id, $dto->toArray(), $f['empresa']->id);
    }

    public function test_link_uses_app_url_and_refuses_non_https_public_host(): void
    {
        $f = $this->fixture();
        [, $row] = $this->createAccess($f);
        config(['app.url' => 'https://portal.example.test']);
        self::assertSame('https://portal.example.test/portal-cliente/Validar-Codigo', app(PortalAccessLinkService::class)->url($row));
        config(['app.url' => 'http://public.example.test']);
        $this->expectExceptionMessage('Configure APP_URL com HTTPS');
        app(PortalAccessLinkService::class)->url($row);
    }
}
