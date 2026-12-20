<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    /**
     * Log out users whose account was deactivated.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() !== null && ! $request->user()->is_active) {
            if (! $request->hasSession()) {
                abort(401, 'Akun dinonaktifkan.');
            }

            Auth::logout();
            $request->session()->invalidate();

            if ($request->expectsJson()) {
                abort(401, 'Akun dinonaktifkan.');
            }

            return redirect()->route('login')->withErrors(['email' => 'Akun Anda dinonaktifkan.']);
        }

        return $next($request);
    }
}
