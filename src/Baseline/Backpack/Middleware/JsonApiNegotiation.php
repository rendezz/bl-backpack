<?php

namespace Baseline\Backpack\Middleware;

use Baseline\Backpack\Helpers\JsonApi\JsonApiRequestHelper;
use Baseline\Backpack\Responses\JsonApi\JsonApiResponse;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Does nothing unless the request uses the JSON:API media type.
 */
class JsonApiNegotiation
{
    public function handle(Request $request, Closure $next)
    {
        if (!JsonApiRequestHelper::isJsonApi($request)) {
            return $next($request);
        }
        // media type parameters are not allowed on the request content type
        $contentType = (string)$request->header('Content-Type');
        if ($contentType !== '' && str_contains($contentType, JsonApiRequestHelper::MEDIA_TYPE) && str_contains($contentType, ';')) {
            return JsonApiResponse::error(415, 'Unsupported Media Type');
        }
        try {
            return $next($request);
        } catch (ValidationException $e) {
            return JsonApiResponse::validationError($e->validator);
        } catch (ModelNotFoundException) {
            return JsonApiResponse::error(404, 'Not Found');
        } catch (AuthenticationException) {
            return JsonApiResponse::error(401, 'Unauthenticated');
        } catch (HttpExceptionInterface $e) {
            return JsonApiResponse::error($e->getStatusCode(), \Symfony\Component\HttpFoundation\Response::$statusTexts[$e->getStatusCode()] ?? 'Error', $e->getMessage() ?: null);
        }
    }
}
