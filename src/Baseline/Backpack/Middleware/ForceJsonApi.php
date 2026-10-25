<?php

namespace Baseline\Backpack\Middleware;

use Baseline\Backpack\Helpers\JsonApi\JsonApiRequestHelper;
use Closure;

/**
 * The api routes always speak JSON:API, whatever Accept header the client sent.
 */
class ForceJsonApi
{
    public function handle($request, Closure $next)
    {
        $request->headers->set('Accept', JsonApiRequestHelper::MEDIA_TYPE);
        return $next($request);
    }
}
