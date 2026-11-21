<?php

namespace Baseline\Backpack\Operations;

use Baseline\Backpack\ApiSpec\ApiSpecBuilder;
use Baseline\Backpack\Controller\CrudSecurity;
use Baseline\Backpack\Controller\JsonApi\JsonApiSupport;
use Baseline\Backpack\Helpers\ControllerHelper;
use Baseline\Backpack\Responses\JsonApi\JsonApiResponse;
use Illuminate\Database\Eloquent\Model;

/**
 * The api side of ShowOperation: GET {route}/{id} answered as JSON:API, and GET {route}/{id}/{relation} for every
 * relationship registered for 'show' with registerApiRelationships().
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
        $idConstraint = [$routeName => '^(\d+|[a-zA-Z0-9-]+-[a-zA-Z0-9-]+)$']; // only integers, or hyphenated strings (e.g. UUIDs)
        $this->registerApiDocumentation('show', "Returns a single {$entity} resource identified by its route parameter.");
        ControllerHelper::setupApiRoute(
            'get',
            $routeName,
            $controller,
            'show',
            '/{' . $routeName . '}',
            'showJsonApiEntry',
            'show',
            $idConstraint,
            'show',
            $this->apiDocumentation('show'),
            $this->apiDocumentation()
        );
        $this->setupRelatedApiRoutes($routeName, $controller, $idConstraint);
    }

    /**
     * GET {route}/{id}/{relation} for each registered relationship. Relationships are registered in the defaults, which
     * only run during a request, so they are read from a controller built without its constructor, as the api spec does.
     */
    private function setupRelatedApiRoutes($routeName, $controller, array $idConstraint): void
    {
        if (!ControllerHelper::apiEnabled() || !ControllerHelper::hasJsonApiRoutes($controller)) {
            return;
        }
        $probe = (new \ReflectionClass(static::class))->newInstanceWithoutConstructor();
        if (property_exists($probe, 'basename')) {
            $probe->basename = $routeName;
        }
        $relationships = (new ApiSpecBuilder())->withDefaults($probe)->jsonApiRelationships('show');
        $entity = $this->jsonApiEntityName($routeName);
        foreach ($relationships as $relation => $related) {
            ControllerHelper::setupApiRoute(
                'get',
                $routeName,
                $controller,
                'related.' . $relation,
                '/{' . $routeName . '}/' . $relation,
                'showJsonApiRelated',
                'show',
                $idConstraint,
                'related',
                "Returns the " . implode(' or ', (array)$related) . " resource(s) of the '{$relation}' relationship of a single {$entity} resource. Many-valued relationships are paged with `page[number]` and `page[size]`.",
                $this->apiDocumentation(),
                ['api_relation' => $relation]
            );
        }
    }

    /** Return one API resource through the crud panel's scoped entry lookup. */
    public function showJsonApiEntry()
    {
        $this->checkAccessOrFail();
        return $this->jsonApiEntryResponse($this->crud->getCurrentEntry());
    }

    /** The resource(s) of one registered relationship of the current entry, as that related controller exposes them. */
    public function showJsonApiRelated()
    {
        $this->checkAccessOrFail();
        if ($error = $this->jsonApiGate()) {
            return $error;
        }
        $name = (string)request()->route()->getAction('api_relation');
        $registered = $this->jsonApiRelationships('show');
        $descriptor = $this->jsonApiRelationshipDescriptors('show')[$name] ?? null;
        if (!$descriptor) {
            return JsonApiResponse::error(404, 'Not Found', "Unknown relationship '$name'", null);
        }
        $registeredRelated = $registered[$name];
        if ($denied = $this->jsonApiUnreadableRelated($registeredRelated)) {
            return JsonApiResponse::error(403, 'Forbidden', "The token cannot read '{$denied}' resources", null);
        }
        $entry = $this->crud->getCurrentEntry();
        $resource = function (Model $model) use ($registeredRelated) {
            $basename = $this->jsonApiRelatedBasenameOf($registeredRelated, $model);
            return $basename === null ? null : $this->jsonApiRelatedController($basename)->jsonApiIncludedResource($model, $basename);
        };
        $method = $descriptor['method'];
        $builder = $descriptor['builder'];

        if (!$descriptor['many']) {
            $model = match (true) {
                $descriptor['kind'] === 'method' => $entry->$method(),
                isset($descriptor['morph']) => $entry->getRelationValue($method),
                default => $this->jsonApiApplyBuilder($entry->$method(), $builder)->first(),
            };
            return JsonApiResponse::document(['data' => $model ? $resource($model) : null]);
        }

        $max = (int)config('bl-backpack.api.json_api.max_page_size', 100);
        $size = min(max((int)request()->input('page.size', config('bl-backpack.api.json_api.page_size', 25)), 1), $max);
        $number = max((int)request()->input('page.number', 1), 1);
        if ($descriptor['kind'] === 'method') {
            $all = collect($entry->$method())->values();
            $total = $all->count();
            $models = $all->forPage($number, $size);
        } else {
            $relation = $this->jsonApiApplyBuilder($entry->$method(), $builder);
            $total = (clone $relation)->count();
            $models = $relation->orderBy($relation->getRelated()->getQualifiedKeyName())->forPage($number, $size)->get();
        }
        $last = max((int)ceil($total / $size), 1);
        $link = fn(int $page) => url()->current() . '?' . http_build_query(
            array_replace_recursive(request()->query(), ['page' => ['number' => $page, 'size' => $size]]));
        $data = $models->map($resource)->filter()->values()->all();
        $count = count($data);
        return JsonApiResponse::document([
            'data' => $data,
            'meta' => [
                'total' => $total,
                'current_page' => $number,
                'per_page' => $size,
                'last_page' => $last,
                'from' => $count ? ($number - 1) * $size + 1 : null,
                'to' => $count ? ($number - 1) * $size + $count : null,
            ],
            'links' => [
                'self' => $link($number),
                'first' => $link(1),
                'prev' => $number > 1 ? $link($number - 1) : null,
                'next' => $number < $last ? $link($number + 1) : null,
                'last' => $link($last),
            ],
        ]);
    }
}
