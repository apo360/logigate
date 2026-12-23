<?php

namespace App\Http\Controllers;

use App\Application\Honga\SincronizarContaHonga;
use App\Http\Responses\LoginResponse;
use App\Infrastructure\Honga\HongaAuthClient;
use App\Models\HongaSession;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class HongaAuthController extends Controller
{
    public function redirect(Request $request, HongaAuthClient $client)
    {
        $state = Str::random(64);
        $verifier = Str::random(64);
        $url = $client->authorizationUrl($state, $verifier);
        $request->session()->put('honga_oauth', ['state' => $state, 'verifier' => $verifier, 'expires' => now()->addMinutes(10)->timestamp]);

        return redirect()->away($url);
    }

    public function callback(Request $request, HongaAuthClient $client, SincronizarContaHonga $sync)
    {
        $pending = $request->session()->pull('honga_oauth');
        abort_unless(is_array($pending) && is_string($request->query('state'))
            && hash_equals($pending['state'], $request->query('state'))
            && $pending['expires'] >= now()->timestamp, 419, 'A tentativa de entrada expirou.');
        if ($request->has('error')) {
            return redirect()->route('login')->withErrors(['honga' => 'A entrada foi cancelada na Honga Yetu.']);
        }
        $request->validate(['code' => ['required', 'string', 'max:2000']]);
        try {
            $data = $client->exchange($request->query('code'), $pending['verifier']);
            $user = $sync->execute($data['user']);
            $id = (string) Str::uuid();
            $centralId = $data['honga_session_id'] ?? null;
            if (is_string($centralId) && $centralId !== '') {
                $client->registerSession($data['access_token'], $centralId, $id);
            }
            HongaSession::create([
                'id' => $id, 'user_id' => $user->id, 'central_session_id' => $centralId,
                'access_token' => $data['access_token'], 'expires_at' => now()->addSeconds((int) $data['expires_in']),
            ]);
        } catch (ConnectionException) {
            return redirect()->route('login')->withErrors(['honga' => 'A Honga Yetu não está disponível. Tenta novamente.']);
        } catch (ValidationException $error) {
            return redirect()->route('login')->withErrors($error->errors());
        }
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put('honga_session_id', $id);
        if (! $user->empresas()->exists()) {
            return redirect()->route('honga.registo');
        }

        return app(LoginResponse::class)->toResponse($request);
    }

    public function logout(Request $request, HongaAuthClient $client)
    {
        $session = HongaSession::whereKey($request->session()->get('honga_session_id'))
            ->where('user_id', Auth::id())->first();
        $centralId = $session?->central_session_id;
        if ($session) {
            $token = $session->access_token;
            $session->update(['revoked_at' => now(), 'access_token' => null]);
            if ($token) {
                try { $client->revoke($token); } catch (ConnectionException) { /* Local revocation is authoritative here. */ }
            }
        }
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        if ($centralId && config('honga.logout_url')) {
            $url = config('honga.logout_url');
            return redirect()->away($url.(str_contains($url, '?') ? '&' : '?').http_build_query([
                'session' => $centralId, 'continue' => route('login'),
            ]));
        }

        return redirect()->route('login');
    }

    public function silentLogout(Request $request)
    {
        $id = $request->session()->get('honga_session_id');
        $received = $request->query('session_id');
        if (is_string($id) && is_string($received) && hash_equals($id, $received)) {
            HongaSession::whereKey($id)->where('user_id', Auth::id())->update(['revoked_at' => now(), 'access_token' => null]);
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }
}
