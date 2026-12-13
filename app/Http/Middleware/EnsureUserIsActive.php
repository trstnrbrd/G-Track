<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out an account the owner has deactivated, on its very next request.
 *
 * Deactivating also deletes the user's stored sessions, but this is what
 * actually guarantees it: it doesn't depend on the session driver, and it
 * also catches a "remember me" cookie.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isDeactivated()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $message = 'This account has been deactivated. Ask the shop owner if you need it back.';

            if ($request->expectsJson()) {
                abort(401, $message);
            }

            return redirect()->route('login')->with('status', $message);
        }

        return $next($request);
    }
}
