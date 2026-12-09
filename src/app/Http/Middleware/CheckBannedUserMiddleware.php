<?php

namespace App\Http\Middleware;

use App\Models\User\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class CheckBannedUserMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || (! $user->is_ban && (int) $user->session_version === $request->session()->get(User::SESSION_VERSION_KEY, 0))) {
            return $next($request);
        }

        $blocked = $user->is_ban;
        $message = $blocked ? User::BANNED_MESSAGE : 'Сеанс завершён. Войдите в аккаунт снова.';
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        if (! $request->inertia() && ($request->expectsJson() || $request->is('daily/api/*', 'api/*'))) {
            return response()->json(['code' => $blocked ? 'account_blocked' : 'unauthenticated', 'message' => $message], $blocked ? 403 : 401);
        }

        $request->session()->flash('accountNotice', $message);
        return $request->inertia() ? Inertia::location(route('login')) : redirect()->route('login');
    }
}
