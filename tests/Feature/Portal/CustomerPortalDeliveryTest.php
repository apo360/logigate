<?php

namespace Tests\Feature\Portal;

use App\Application\Customer\Actions\CriarCredenciaisClientePortalAction;
use App\Application\Customer\Actions\RedefinirCredenciaisClientePortalAction;
use App\Application\Customer\Services\CustomerPortalDeliveryService;
use App\Application\Customer\Services\PortalAccessLinkService;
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
            'portal-access.queue_connection' => 'database', 'portal-access.expire_minutes' => 60]);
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

    private function createAccess(array $f): array
    {
        $dto = app(CriarCredenciaisClientePortalAction::class)->execute($f['customer']->id);
        $row = PortalAccessNotification::query()->findOrFail($dto->notificationId);
        $portal = ClientePortal::query()->findOrFail($row->cliente_portal_id);

        return [$dto, $row, $portal];
    }

    private function runJob(PortalAccessNotification $row): void
    {
        (new SendPortalAccessWhatsApp($row->id, $row->attempt))->handle(app(PortalAccessLinkService::class), app(PortalWhatsAppService::class));
    }

    private function acceptMeta(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.fictional']]])]);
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

    public function test_message_contains_dispatcher_company_username_and_one_use_link(): void
    {
        $f = $this->fixture();
        [, $row, $portal] = $this->createAccess($f);
        $this->acceptMeta();
        $this->runJob($row);
        self::assertSame('accepted', $row->fresh()->status);
        self::assertSame('wamid.fictional', $row->fresh()->provider_message_id);
        Http::assertSent(fn ($request) => $request['to'] === '244900000000'
            && $request['template']['name'] === 'portal_secure_access'
            && count($request['template']['components'][0]['parameters']) === 3
            && $request['template']['components'][0]['parameters'][0]['text'] === $f['empresa']->Empresa
            && $request['template']['components'][0]['parameters'][1]['text'] === $portal->username
            && str_contains($request['template']['components'][0]['parameters'][2]['text'], '#token=')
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
        [, $row, $portal] = $this->createAccess($f);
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
        [, $row, $portal] = $this->createAccess($f);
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
        [, $row] = $this->createAccess($f);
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
        Mail::assertSent(ClientePortalCredentialsMail::class, fn ($mail) => str_contains($mail->activationUrl, '#token=')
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
        [$dto, $row, $portal] = $this->createAccess($f);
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
        self::assertStringStartsWith('https://portal.example.test/portal-cliente/Definir-Senha/', app(PortalAccessLinkService::class)->url($row));
        config(['app.url' => 'http://public.example.test']);
        $this->expectExceptionMessage('Configure APP_URL com HTTPS');
        app(PortalAccessLinkService::class)->url($row);
    }
}
