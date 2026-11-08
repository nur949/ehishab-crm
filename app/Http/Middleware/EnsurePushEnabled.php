<?php

namespace App\Http\Middleware;

use App\Http\Controllers\ImpersonationController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Nothing opens until this device has notifications on. Viewing as someone else is not their device. */
class EnsurePushEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('push.*', 'logout', 'impersonate.stop')
            || $request->session()->get('push_ok')
            || $request->user()?->is_superadmin
            || $request->session()->has(ImpersonationController::SESSION_KEY)
            || setting('push_required', '1') === '0') {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Turn on notifications first.', 'redirect' => route('push.gate')], 409);
        }
        if ($request->isMethod('GET')) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return redirect()->route('push.gate');
    }
}
