<?php

namespace Baseline\Backpack\Middleware;

use Closure;

/**
 * Wraps the application's CSRF middleware (passed as the parameter) so token authenticated
 * API requests, which are not cookie based, are not subject to CSRF checks.
 */
class CsrfUnlessBearer
{
    public function handle($request, Closure $next, string $original)
    {
        if ($request->bearerToken()) {
            return $next($request);
        }
        return app($original)->handle($request, $next);
    }
}
