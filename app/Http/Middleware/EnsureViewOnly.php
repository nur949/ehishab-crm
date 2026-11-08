<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A view-only account reads everything and changes nothing. Checked on every
 * route rather than per button, so a page added later cannot let a write through.
 */
class EnsureViewOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->isViewOnly()) {
            return $next($request);
        }

        // Their own session and details are theirs to manage.
        if ($request->routeIs('logout', 'impersonate.stop', 'profile.update', 'push.*', 'notifications.read')) {
            return $next($request);
        }

        // These pages only exist to change something (the feedback page makes a review link).
        $opensAForm = $request->routeIs('*.create', '*.edit', 'feedback.show');
        abort_if($opensAForm || ! $request->isMethodSafe(), 403, 'This account can only view.');

        return $next($request);
    }
}
