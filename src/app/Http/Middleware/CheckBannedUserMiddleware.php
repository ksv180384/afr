<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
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
        if ($request->user()?->is_ban) {
            if ($request->inertia()) {
                return back()->withErrors(['ban' => 'Ваш аккаунт заблокирован.']);
            }

            abort(403, 'Ваш аккаунт заблокирован.');
        }

        return $next($request);
    }
}
