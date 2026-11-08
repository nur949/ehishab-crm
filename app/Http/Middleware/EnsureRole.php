<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * role:staff, role:student, role:partner or several (role:student,partner).
 * A signed-in user in the wrong area is sent to their own home instead of a 403.
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        $allowed = $user && collect($roles)->contains(fn ($role) => $role === 'staff' ? $user->isStaff() : $user->role?->value === $role);

        if (! $allowed) {
            if ($request->expectsJson()) {
                abort(403);
            }

            return $user ? redirect()->to($user->homeRoute()) : redirect()->guest(route('login'));
        }

        return $next($request);
    }
}
