<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Filters in the address are single values; ?q[]=x would otherwise reach code that expects text. */
class ScalarFilters
{
    private const KEYS = ['q', 'month', 'status', 'day', 'type', 'method', 'phone', 'tab', 'engineer', 'seller', 'supplier', 'installed', 'due', 'district', 'filter', 'user', 'export', 'page'];

    public function handle(Request $request, Closure $next): Response
    {
        foreach (self::KEYS as $key) {
            if (is_array($request->query($key))) {
                $request->query->remove($key);
            }
        }

        return $next($request);
    }
}
