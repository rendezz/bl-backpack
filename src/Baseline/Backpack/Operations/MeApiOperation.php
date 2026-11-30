<?php

namespace Baseline\Backpack\Operations;

use Baseline\Backpack\Controller\CrudSecurity;
use Baseline\Backpack\Controller\JsonApi\JsonApiSupport;
use Baseline\Backpack\Helpers\ControllerHelper;
use Baseline\Backpack\Responses\JsonApi\JsonApiResponse;

/**
 * GET {route}/me: the logged in user's resource, rendered with the 'show' attributes of the controller.
 * Attach it to a controller whose model is the user (e.g. UserController). The route is registered without an id,
 * so it does not clash with ShowApiOperation.
 */
trait MeApiOperation
{
    // We need this for our automatic limits
    use CrudSecurity;
    use JsonApiSupport;

    /**
     * @param $segment
     * @param $routeName
     * @param $controller
     */
    protected function setupMeApiRoutes($segment, $routeName, $controller)
    {
        $this->registerApiDocumentation('me', 'Returns the resource of the logged in user, using the show attributes.');
        ControllerHelper::setupApiRoute(
            'get',
            $routeName,
            $controller,
            'me',
            '/me',
            'showJsonApiMe',
            'show',
            [],
            'me',
            $this->apiDocumentation('me'),
            $this->apiDocumentation()
        );
    }

    /** The logged in user as a JSON:API resource. */
    public function showJsonApiMe()
    {
        $user = backpack_user();
        if (!$user) {
            return JsonApiResponse::error(401, 'Unauthorized', 'No logged in user');
        }
        $this->checkTokenAbilityOrFail($user);
        return $this->jsonApiEntryResponse($user);
    }
}
