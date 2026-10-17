<?php

namespace Baseline\Backpack\Middleware;

use Baseline\Backpack\JsonApi\JsonApiRequest;
use Closure;

/**
 * The api routes always speak JSON:API, whatever Accept header the client sent.
 */
class ForceJsonApi
{
    public function handle($request, Closure $next)
    {
        $request->headers->set('Accept', JsonApiRequest::MEDIA_TYPE);
        return $next($request);
    }
}
