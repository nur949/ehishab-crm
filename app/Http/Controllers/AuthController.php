<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function show()
    {
        return Auth::check() ? redirect()->route('dashboard') : view('auth.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email|max:190',
            'password' => 'required|string|max:200',
        ]);

        // Throttle per IP and per account, so attackers cannot rotate either one.
        $ipKey = 'login-ip|'.$request->ip();
        $userKey = 'login-user|'.Str::lower($data['email']);
        foreach ([$ipKey => 8, $userKey => 5] as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                Log::warning('Login locked out', ['ip' => $request->ip()]);
                throw ValidationException::withMessages([
                    'email' => 'Too many attempts. Try again in '.ceil(RateLimiter::availableIn($key) / 60).' minutes.',
                ]);
            }
        }

        // Always remembered: the team works from their own phones and should never be signed out on their own.
        if (! Auth::attempt($data + ['is_active' => true, 'removed_at' => null], remember: true)) {
            RateLimiter::hit($ipKey, 900);
            RateLimiter::hit($userKey, 900);
            Log::notice('Login failed', ['ip' => $request->ip()]);
            throw ValidationException::withMessages(['email' => 'These credentials do not match an active account.']);
        }

        RateLimiter::clear($userKey);
        $request->session()->regenerate();
        Auth::user()->forceFill(['last_login_at' => now()])->save();

        $target = redirect()->intended(route('dashboard'))->getTargetUrl();

        return $this->done('Signed in.', $target);
    }

    public function logout(Request $request)
    {
        PushController::dropDevice($request);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
