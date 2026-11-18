<?php

namespace Baseline\Backpack\Operations;

use Baseline\Backpack\Controller\CrudSecurity;
use Baseline\Backpack\Controller\JsonApi\JsonApiShowSupport;
use Baseline\Backpack\Controller\JsonApi\JsonApiSupport;
use Baseline\Backpack\Helpers\ControllerHelper;

/**
 * The api side of ShowOperation: GET {route}/{id} answered as JSON:API.
 * ListOperation only registers its own show route when this trait is absent.
 */
trait ShowApiOperation
{
    // We need this for our automatic limits
    use CrudSecurity;
    use JsonApiSupport;

    /**
     * @param $segment
     * @param $routeName
     * @param $controller
     */
    protected function setupShowApiRoutes($segment, $routeName, $controller)
    {
        $entity = $this->jsonApiEntityName($routeName);
        $this->registerApiDocumentation('show', "Returns a single {$entity} resource identified by its route parameter.");
        ControllerHelper::setupApiRoute(
            'get',
            $routeName,
            $controller,
            'show',
            '/{' . $routeName . '}',
            'showJsonApiEntry',
            'show',
            [$routeName => '^(\d+|[a-zA-Z0-9-]+-[a-zA-Z0-9-]+)$'], // only integers, or hyphenated strings (e.g. UUIDs)
            'show',
            $this->apiDocumentation('show'),
            $this->apiDocumentation()
        );
    }

    /** Return one API resource through the crud panel's scoped entry lookup. */
    public function showJsonApiEntry()
    {
        $this->checkAccessOrFail();
        return $this->jsonApiEntryResponse($this->crud->getCurrentEntry());
    }
}
