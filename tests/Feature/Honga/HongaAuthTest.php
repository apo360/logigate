<?php

namespace Tests\Feature\Honga;

use App\Models\HongaSession;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class HongaAuthTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(getenv('V1_TEST_DATABASE') ?: 'logigate_testing', config('database.connections.mysql.database'));
        config(['honga.url' => 'https://central.test', 'honga.client_id' => 'aduaneiro',
            'honga.client_secret' => 'client-secret', 'honga.local_login' => false]);
        Http::preventStrayRequests();
    }

    public function test_redirect_has_state_pkce_and_the_registered_callback(): void
    {
        $response = $this->get('/honga-auth/redirect')->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertSame('aduaneiro', $query['client_id']);
        $this->assertSame(route('honga.callback'), $query['redirect_uri']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $response->assertSessionHas('honga_oauth.state', $query['state']);
    }

    public function test_missing_wrong_and_expired_state_never_exchange_a_code(): void
    {
        $this->get('/honga-auth/callback?code=secret&state=wrong')->assertStatus(419);
        $this->withSession(['honga_oauth' => ['state' => 'right', 'verifier' => 'verifier', 'expires' => now()->addMinute()->timestamp]])
            ->get('/honga-auth/callback?code=secret&state=wrong')->assertStatus(419)->assertSessionMissing('honga_oauth');
        $this->withSession(['honga_oauth' => ['state' => 'right', 'verifier' => 'verifier', 'expires' => now()->subMinute()->timestamp]])
            ->get('/honga-auth/callback?code=secret&state=right')->assertStatus(419);
        Http::assertNothingSent();
    }

    public function test_callback_creates_a_central_identity_and_encrypts_its_token(): void
    {
        $remoteId = random_int(10000000, 20000000);
        $email = Str::uuid().'@example.test';
        Http::fake([
            'central.test/oauth/token' => Http::response(['access_token' => 'opaque-token', 'expires_in' => 3600,
                'honga_session_id' => 'central-session', 'user' => ['id' => $remoteId, 'nome' => 'Conta de teste', 'email' => $email]]),
            'central.test/api/v1/auth/sessions' => Http::response(['estado' => 'ok']),
        ]);
        $response = $this->withSession(['honga_oauth' => ['state' => 'right', 'verifier' => 'verifier', 'expires' => now()->addMinute()->timestamp]])
            ->get('/honga-auth/callback?code=one-use-code&state=right');
        $response->assertRedirect(route('honga.registo'))->assertSessionMissing('honga_oauth');
        $user = User::where('honga_user_id', $remoteId)->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $session = HongaSession::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('opaque-token', $session->access_token);
        $this->assertNotSame('opaque-token', $session->getRawOriginal('access_token'));
        Http::assertSent(fn ($request) => $request->url() === 'https://central.test/api/v1/auth/sessions'
            && $request->hasHeader('Authorization', 'Bearer opaque-token') && $request['client_session_id'] === $session->id);
    }

    public function test_email_collision_cannot_take_over_a_local_account(): void
    {
        $user = User::create(['name' => 'Conta local', 'email' => Str::uuid().'@example.test', 'password' => 'local-password']);
        Http::fake(['central.test/oauth/token' => Http::response(['access_token' => 'opaque-token', 'expires_in' => 3600,
            'user' => ['id' => random_int(10000000, 20000000), 'nome' => 'Outro titular', 'email' => $user->email]])]);
        $this->withSession(['honga_oauth' => ['state' => 'right', 'verifier' => 'verifier', 'expires' => now()->addMinute()->timestamp]])
            ->get('/honga-auth/callback?code=one-use-code&state=right')->assertRedirect(route('login'))->assertSessionHasErrors('honga');
        $this->assertGuest();
        $this->assertNull($user->fresh()->honga_user_id);
    }

    public function test_local_password_login_and_registration_are_disabled_by_configuration(): void
    {
        $this->post('/login', ['email' => 'legacy@example.test', 'password' => 'password'])->assertRedirect(route('honga.redirect'));
        $this->get('/register')->assertRedirect(route('honga.redirect'));
        $this->get('/login')->assertSee('Entrar com a Honga Yetu')->assertDontSee('name="password"', false);
    }

    public function test_revoked_session_cannot_continue_using_a_file_or_array_session(): void
    {
        $user = User::create(['name' => 'Conta Honga', 'email' => Str::uuid().'@example.test', 'password' => 'random-password']);
        $user->forceFill(['honga_user_id' => random_int(10000000, 20000000)])->save();
        $session = HongaSession::create(['id' => (string) Str::uuid(), 'user_id' => $user->id,
            'expires_at' => now()->addHour(), 'revoked_at' => now()]);
        $this->actingAs($user)->withSession(['honga_session_id' => $session->id])->get('/completar-registo')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_legacy_login_remains_available_only_when_local_login_is_enabled(): void
    {
        config(['honga.local_login' => true]);
        $user = User::create(['name' => 'Conta local', 'email' => Str::uuid().'@example.test', 'password' => 'local-password']);
        $this->post('/login', ['email' => $user->email, 'password' => 'local-password'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }
}
