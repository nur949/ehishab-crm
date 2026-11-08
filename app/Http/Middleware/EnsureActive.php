<?php

namespace App\Http\Middleware;

use App\Enums\Permission;
use App\Http\Controllers\ImpersonationController;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Signs out a user whose account was switched off while they were signed in. */
class EnsureActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $viewer = ($id = $request->session()->get(ImpersonationController::SESSION_KEY)) ? User::find($id) : null;
        $viewerGone = $request->session()->has(ImpersonationController::SESSION_KEY)
            && (! $viewer || ! $viewer->is_active || $viewer->removed_at || ! $viewer->hasPermission(Permission::Impersonate));
        // A password changed somewhere else ends this session too. Kept per person, so viewing as someone does not trip it.
        $passwordChanged = false;
        if ($user = $request->user()) {
            $key = 'pw_'.$user->id;
            $stamp = substr(hash('sha256', (string) $user->getAuthPassword()), 0, 16);
            $passwordChanged = $request->session()->has($key) && $request->session()->get($key) !== $stamp;
            $request->session()->put($key, $stamp);
        }
        if ($request->user() && (! $request->user()->is_active || $request->user()->removed_at || $viewerGone || $passwordChanged)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'Your account is switched off. Ask an administrator.']);
        }

        return $next($request);
    }
}
