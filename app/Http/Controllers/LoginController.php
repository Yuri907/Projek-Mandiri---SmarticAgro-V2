<?php

namespace App\Http\Controllers;

use App\Support\LoginAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class LoginController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    public function show(): View
    {
        return view('auth.login', [
            'hasAccounts' => LoginAccounts::parse(config('login.users')) !== [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'max:200'],
        ], [
            'required' => 'Username dan password wajib diisi.',
        ]);

        $throttleKey = 'login:'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            return $this->fail('Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($throttleKey).' detik.');
        }

        $hash = LoginAccounts::hashFor($data['username']);

        if ($hash === null || ! Hash::check($data['password'], $hash)) {
            RateLimiter::hit($throttleKey, 60);

            return $this->fail('Username atau password salah.');
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();
        $request->session()->put('login', [
            'name' => $data['username'],
            'key' => LoginAccounts::fingerprint($hash),
        ]);

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function fail(string $message): RedirectResponse
    {
        return back()->withInput(request()->only('username'))->withErrors(['username' => $message]);
    }
}
