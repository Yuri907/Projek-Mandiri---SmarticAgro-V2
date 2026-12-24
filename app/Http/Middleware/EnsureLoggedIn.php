<?php

namespace App\Http\Middleware;

use App\Support\LoginAccounts;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureLoggedIn
{
    public function handle(Request $request, Closure $next): Response
    {
        $hash = LoginAccounts::hashFor((string) $request->session()->get('login.name'));

        if ($hash !== null && hash_equals(LoginAccounts::fingerprint($hash), (string) $request->session()->get('login.key'))) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json([
                'error' => ['code' => 'UNAUTHENTICATED', 'message' => 'Silakan login terlebih dahulu.'],
            ], 401);
        }

        return redirect()->guest(route('login'));
    }
}
