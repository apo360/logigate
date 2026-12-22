<?php

namespace App\Http\Middleware;

use App\Models\HongaSession;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ValidarSessaoHonga
{
    public function handle(Request $request, Closure $next)
    {
        if ($id = $request->session()->get('honga_session_id')) {
            $valid = HongaSession::whereKey($id)->where('user_id', Auth::id())
                ->whereNull('revoked_at')->where('expires_at', '>', now())->exists();
            if (! $valid || $request->user()?->honga_disabled_at || $request->user()?->is_blocked || ! $request->user()?->is_active) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                return $request->expectsJson() ? response()->json(['message' => 'Sessão terminada.'], 401)
                    : redirect()->route('login')->with('status', 'A sessão Honga Yetu terminou. Entra novamente.');
            }
        }
        if ((! config('honga.local_login') && ($request->is('register') || ($request->isMethod('POST') && $request->is('login'))))
            || ($request->isMethod('POST') && $request->is('login') && is_string($request->input('email'))
                && User::where('email', $request->input('email'))->whereNotNull('honga_user_id')->exists())) {
            return redirect()->route('honga.redirect');
        }

        return $next($request);
    }
}
