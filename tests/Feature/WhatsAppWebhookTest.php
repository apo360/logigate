<?php

namespace Tests\Feature;

use App\Models\EmpresaIntegracao;
use App\Models\PortalAccessNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Processo\ProcessoTestFixtures;
use Tests\TestCase;

class WhatsAppWebhookTest extends TestCase
{
    use DatabaseTransactions;
    use ProcessoTestFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.whatsapp.webhook_verify_token' => 'fictional-verify-token', 'services.whatsapp.app_secret' => 'fictional-app-secret']);
        Http::preventStrayRequests();
        Queue::fake();
        Mail::fake();
    }

    private function connection(string $phoneId, string $wamid = 'wamid.fictional'): array
    {
        [, $empresa] = $this->createTenant('HOOK-'.bin2hex(random_bytes(3)));
        $connection = new EmpresaIntegracao(['empresa_id' => $empresa->id, 'tipo' => 'whatsapp', 'provedor' => 'meta_whatsapp', 'estado' => 'activo']);
        $connection->setCredentials(['phone_number_id' => $phoneId, 'access_token' => 'fictional-access-token']);
        $connection->saveQuietly();
        $row = PortalAccessNotification::query()->create([
            'id' => (string) Str::uuid(), 'empresa_id' => $empresa->id, 'customer_id' => 123456, 'cliente_portal_id' => 123456,
            'operation' => 'create', 'credential_version' => str_repeat('a', 64), 'token_hash' => hash('sha256', 'fictional-token'),
            'expires_at' => now()->addHour(), 'recipient' => '244900000000', 'status' => 'accepted', 'attempt' => 1,
            'provider_message_id' => $wamid, 'accepted_at' => now(),
        ]);

        return [$connection, $row];
    }

    private function payload(string $phoneId = '123456', string $wamid = 'wamid.fictional', string $status = 'delivered', string $timestamp = '1700000100'): array
    {
        return ['object' => 'whatsapp_business_account', 'entry' => [['id' => 'fictional-waba', 'changes' => [[
            'field' => 'messages', 'value' => ['messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => $phoneId],
                'statuses' => [['id' => $wamid, 'status' => $status, 'timestamp' => $timestamp]]],
        ]]]]];
    }

    private function postSigned(array|string $payload, ?string $secret = null): TestResponse
    {
        $raw = is_string($payload) ? $payload : json_encode($payload, JSON_THROW_ON_ERROR);

        return $this->call('POST', '/api/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $raw, $secret ?? 'fictional-app-secret'),
        ], $raw);
    }

    public function test_get_returns_challenge_as_plain_text_with_real_dotted_query_keys(): void
    {
        $this->get('/api/webhooks/whatsapp?'.http_build_query([
            'hub.mode' => 'subscribe', 'hub.verify_token' => 'fictional-verify-token', 'hub.challenge' => '000123456',
        ]))->assertOk()->assertContent('000123456')->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
    }

    public function test_get_rejects_wrong_token_mode_and_unconfigured_token(): void
    {
        $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=1')->assertForbidden();
        $this->get('/api/webhooks/whatsapp?hub.mode=unsubscribe&hub.verify_token=fictional-verify-token&hub.challenge=1')->assertForbidden();
        config(['services.whatsapp.webhook_verify_token' => null]);
        $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=&hub.challenge=1')->assertForbidden();
    }

    public function test_post_rejects_invalid_missing_and_verify_token_signatures(): void
    {
        [, $row] = $this->connection('123456');
        $this->postJson('/api/webhooks/whatsapp', $this->payload(), ['X-Hub-Signature-256' => 'sha256='.str_repeat('0', 64)])->assertForbidden();
        $this->postJson('/api/webhooks/whatsapp', $this->payload())->assertForbidden();
        $this->postSigned($this->payload(), 'fictional-verify-token')->assertForbidden();
        config(['services.whatsapp.app_secret' => '']);
        $this->postSigned($this->payload())->assertForbidden();
        self::assertNull($row->fresh()->whatsapp_delivery_status);
    }

    public function test_signature_is_checked_against_exact_raw_bytes(): void
    {
        [, $row] = $this->connection('123456');
        $compact = json_encode($this->payload(), JSON_THROW_ON_ERROR);
        $pretty = " \n".json_encode($this->payload(), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n";
        $this->call('POST', '/api/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $compact, 'fictional-app-secret'),
        ], $pretty)->assertForbidden();
        self::assertNull($row->fresh()->whatsapp_delivery_status);
        $this->postSigned($pretty)->assertOk();
        self::assertSame('delivered', $row->fresh()->whatsapp_delivery_status);
    }

    public function test_repeated_event_is_idempotent_and_does_not_touch_credentials_or_queue(): void
    {
        [, $row] = $this->connection('123456');
        $before = $row->only(['status', 'token_hash', 'credential_version', 'expires_at', 'attempt', 'consumed_at']);
        $this->postSigned($this->payload())->assertOk();
        $updatedAt = $row->fresh()->updated_at->toISOString();
        $this->travel(1)->minutes();
        try {
            $this->postSigned($this->payload())->assertOk();
            self::assertSame($updatedAt, $row->fresh()->updated_at->toISOString());
            self::assertEquals($before, $row->fresh()->only(array_keys($before)));
            self::assertSame('delivered', $row->fresh()->whatsapp_delivery_status);
            self::assertSame(1700000100, $row->fresh()->whatsapp_status_timestamp);
        } finally {
            $this->travelBack();
        }
        Queue::assertNothingPushed();
        Mail::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_same_wamid_in_another_company_cannot_be_updated(): void
    {
        [$connectionA, $a] = $this->connection('10001', 'wamid.shared-fictional');
        [, $b] = $this->connection('10002', 'wamid.shared-fictional');
        $payload = $this->payload('10001', 'wamid.shared-fictional');
        $payload['entry'][0]['id'] = (string) $b->empresa_id;
        $payload['empresa_id'] = $b->empresa_id;
        $this->postSigned($payload)->assertOk();
        self::assertSame('delivered', $a->fresh()->whatsapp_delivery_status);
        self::assertNull($b->fresh()->whatsapp_delivery_status);
    }

    public function test_unknown_and_ambiguous_phone_ids_do_not_guess_a_company(): void
    {
        [, $a] = $this->connection('10001');
        [, $b] = $this->connection('10001');
        $this->postSigned($this->payload('99999'))->assertOk();
        $this->postSigned($this->payload('10001'))->assertOk();
        self::assertNull($a->fresh()->whatsapp_delivery_status);
        self::assertNull($b->fresh()->whatsapp_delivery_status);
    }

    public function test_wamid_matching_is_case_sensitive_even_with_database_text_collation(): void
    {
        [, $row] = $this->connection('123456', 'wamid.CaseSensitiveID');
        $this->postSigned($this->payload(wamid: 'wamid.casesensitiveid'))->assertOk();
        self::assertNull($row->fresh()->whatsapp_delivery_status);
        $this->postSigned($this->payload(wamid: 'wamid.CaseSensitiveID'))->assertOk();
        self::assertSame('delivered', $row->fresh()->whatsapp_delivery_status);
    }

    public function test_out_of_order_events_do_not_regress_read_or_delivered_states(): void
    {
        [, $row] = $this->connection('123456');
        $this->postSigned($this->payload(status: 'read', timestamp: '1700000100'))->assertOk();
        foreach (['delivered', 'sent', 'failed'] as $state) {
            $this->postSigned($this->payload(status: $state, timestamp: '1700000200'))->assertOk();
        }
        self::assertSame('read', $row->fresh()->whatsapp_delivery_status);
        self::assertSame(1700000100, $row->fresh()->whatsapp_status_timestamp);
        self::assertStringContainsString('confirmou a leitura', $row->fresh()->message());
    }

    public function test_failed_delivery_stores_only_numeric_error_code_and_never_requeues(): void
    {
        [, $row] = $this->connection('123456');
        $payload = $this->payload(status: 'failed');
        $payload['entry'][0]['changes'][0]['value']['statuses'][0]['errors'] = [[
            'code' => 131026, 'message' => 'private-message-not-to-store', 'error_data' => ['details' => 'private-token-not-to-log'],
        ]];
        Log::spy();
        $this->postSigned($payload)->assertOk();
        self::assertSame('failed', $row->fresh()->whatsapp_delivery_status);
        self::assertSame('131026', $row->fresh()->whatsapp_failure_code);
        self::assertSame('accepted', $row->fresh()->status);
        self::assertStringNotContainsString('private-', $row->fresh()->toJson());
        Log::shouldNotHaveReceived('error');
        Log::shouldNotHaveReceived('warning');
        Queue::assertNothingPushed();
        $this->postSigned($this->payload(status: 'delivered', timestamp: '1700000200'))->assertOk();
        self::assertNull($row->fresh()->whatsapp_failure_code);
    }

    public function test_old_failed_event_does_not_override_newer_sent_event(): void
    {
        [, $row] = $this->connection('123456');
        $this->postSigned($this->payload(status: 'sent', timestamp: '1700000200'))->assertOk();
        $this->postSigned($this->payload(status: 'failed', timestamp: '1700000100'))->assertOk();
        self::assertSame('sent', $row->fresh()->whatsapp_delivery_status);
    }

    public function test_status_preceding_recorded_wamid_can_be_reprocessed(): void
    {
        [, $row] = $this->connection('123456');
        $row->forceFill(['provider_message_id' => null, 'status' => 'sending', 'attempted_at' => now()])->save();
        $this->postSigned($this->payload())->assertStatus(503)->assertHeader('Retry-After', '10');
        self::assertNull($row->fresh()->whatsapp_delivery_status);
        $row->forceFill(['provider_message_id' => 'wamid.fictional', 'status' => 'accepted'])->save();
        $this->postSigned($this->payload())->assertOk();
        self::assertSame('delivered', $row->fresh()->whatsapp_delivery_status);
    }

    public function test_disabled_connection_can_still_receive_receipts_for_previous_sends(): void
    {
        [$connection, $row] = $this->connection('123456');
        $connection->forceFill(['estado' => 'inactivo'])->saveQuietly();
        $this->postSigned($this->payload())->assertOk();
        self::assertSame('delivered', $row->fresh()->whatsapp_delivery_status);
    }

    public function test_malformed_json_is_rejected_but_unknown_valid_events_are_acknowledged(): void
    {
        $this->postSigned('{')->assertStatus(400);
        $this->postSigned('null')->assertStatus(400);
        $this->postSigned(['object' => 'unrelated', 'entry' => []])->assertOk();
        [, $row] = $this->connection('123456');
        $this->postSigned($this->payload(status: 'unsupported-status'))->assertOk();
        $incoming = $this->payload();
        unset($incoming['entry'][0]['changes'][0]['value']['statuses']);
        $incoming['entry'][0]['changes'][0]['value']['messages'] = [['text' => ['body' => 'private incoming text']]];
        $this->postSigned($incoming)->assertOk();
        self::assertNull($row->fresh()->whatsapp_delivery_status);
    }
}
