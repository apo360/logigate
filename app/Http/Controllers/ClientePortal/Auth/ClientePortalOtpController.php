<?php

namespace App\Http\Controllers\ClientePortal\Auth;

use App\Application\Customer\Services\PortalAccessLinkService;
use App\Application\Customer\Services\PortalAccessOtpService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class ClientePortalOtpController extends Controller
{
    private const SESSION_KEY = 'portal_otp_setup';

    public function show(Request $request, PortalAccessOtpService $otp): Response
    {
        $row = $otp->granted($request->session()->get(self::SESSION_KEY));
        if (! $row) {
            $request->session()->forget(self::SESSION_KEY);
        }

        return $this->page($row ? 'password' : 'code', username: $row ? app(PortalAccessLinkService::class)->portal($row)?->username : null);
    }

    public function verify(Request $request, PortalAccessOtpService $otp): Response|RedirectResponse
    {
        $username = $request->input('username');
        $code = $request->input('code');
        $grant = is_string($username) && strlen($username) <= 255 && is_string($code) && strlen($code) <= 32
            ? $otp->verify(trim($username), $code) : null;
        if (! $grant) {
            return $this->page('code', ['O utilizador ou código é inválido, expirou ou já foi utilizado. Após cinco tentativas erradas, peça ao despachante um novo código.'], 422);
        }
        $request->session()->regenerate();
        $request->session()->put(self::SESSION_KEY, $grant);

        return redirect()->route('cliente.portal.otp');
    }

    public function store(Request $request, PortalAccessOtpService $otp): Response|RedirectResponse
    {
        $grant = $request->session()->get(self::SESSION_KEY);
        $row = $otp->granted($grant);
        if (! $row) {
            $request->session()->forget(self::SESSION_KEY);

            return $this->page('code', ['A autorização para definir a senha expirou ou já foi utilizada. Peça um novo código ao despachante.'], 410);
        }
        $validator = Validator::make($request->only('password', 'password_confirmation'), [
            'password' => ['required', 'string', 'max:72', Password::min(12)->letters()->numbers(), 'confirmed',
                function ($attribute, $value, $fail): void {
                    if (is_string($value) && strlen($value) > 72) {
                        $fail('A senha não pode exceder 72 bytes.');
                    }
                }],
        ]);
        if ($validator->fails()) {
            return $this->page('password', $validator->errors()->all(), 422);
        }
        if (! $otp->consume($grant, $request->string('password')->toString())) {
            $request->session()->forget(self::SESSION_KEY);

            return $this->page('code', ['Esta autorização já não está disponível.'], 410);
        }
        $request->session()->forget(self::SESSION_KEY);
        $request->session()->regenerate();

        return redirect()->route('cliente.portal.login')->with('status', 'Senha definida com sucesso. Pode entrar com o seu utilizador e a nova senha.');
    }

    private function page(string $step, array $messages = [], int $status = 200, ?string $username = null): Response
    {
        // Do not flash or echo codes, passwords or session capabilities.
        return response()->view('WebSite.ClienteAppPage.otp_setup', compact('step', 'messages', 'username'), $status)
            ->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
