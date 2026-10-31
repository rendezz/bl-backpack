<?php

namespace Baseline\Backpack\Middleware;

use Baseline\Backpack\Helpers\JsonApi\JsonApiRequestHelper;
use Baseline\Backpack\Responses\JsonApi\JsonApiResponse;
use Closure;

/**
 * JSON:API clients get a 401 document instead of a redirect to the login page, and
 * disabled users/tenants a 403 document.
 */
class JsonApiAuthenticate
{
    public function handle($request, Closure $next)
    {
        if (!JsonApiRequestHelper::isJsonApi($request)) {
            return $next($request);
        }
        $guard = backpack_auth();
        if (!$guard->check()) {
            $response = JsonApiResponse::error(401, 'Unauthenticated');
            if (\Baseline\Backpack\Controller\OAuthController::enabled()) {
                $response->headers->set('WWW-Authenticate', \Baseline\Backpack\Controller\OAuthController::challenge());
            }
            return $response;
        }
        $user = $guard->user();
        $tenant_id = \Baseline\Backpack\Helpers\TenantHelper::currentTenantId();
        if (!$user->enabled
            || ($tenant_id != null && !\Baseline\Backpack\Helpers\TenantHelper::isValidTenant($tenant_id))
        ) {
            return JsonApiResponse::error(403, 'Forbidden', 'The user or tenant is disabled');
        }
        return $next($request);
    }
}
