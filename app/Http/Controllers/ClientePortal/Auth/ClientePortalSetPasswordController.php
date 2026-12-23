<?php

namespace App\Http\Controllers\ClientePortal\Auth;

use App\Application\Customer\Services\PortalAccessLinkService;
use App\Http\Controllers\Controller;
use App\Models\PortalAccessNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\Rules\Password;

class ClientePortalSetPasswordController extends Controller
{
    public function show(string $notification): Response
    {
        $row = PortalAccessNotification::query()->find($notification);
        $available = $row && $row->auth_method !== 'otp' && ! $row->consumed_at && $row->status !== 'superseded' && $row->expires_at->isFuture();

        return $this->page($notification, ! $available, status: $available ? 200 : 410);
    }

    public function store(Request $request, string $notification, PortalAccessLinkService $links): Response|RedirectResponse
    {
        $token = $request->input('token');
        $row = PortalAccessNotification::query()->find($notification);
        if (! is_string($token) || ! $row || ! $links->valid($row, $token)) {
            return $this->page($notification, true, status: 410);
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
            // Never flash a password or the bearer token into the session.
            return $this->page($notification, false, $token, (new ViewErrorBag)->put('default', $validator->errors()), 422);
        }
        if (! $links->consume($notification, $token, $request->string('password')->toString())) {
            return $this->page($notification, true, status: 410);
        }

        return redirect()->route('cliente.portal.login')->with('status', 'Senha definida com sucesso. Pode entrar com o seu utilizador e a nova senha.');
    }

    private function page(string $notification, bool $expired, string $submittedToken = '', ?ViewErrorBag $errors = null, int $status = 200): Response
    {
        return response()->view('WebSite.ClienteAppPage.password_setup', [
            'notificationId' => $notification, 'expired' => $expired, 'submittedToken' => $submittedToken,
            'errors' => $errors ?? new ViewErrorBag,
        ], $status)->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
