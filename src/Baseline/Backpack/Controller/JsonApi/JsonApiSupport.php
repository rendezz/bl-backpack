<?php

namespace Baseline\Backpack\Controller\JsonApi;

use Baseline\Backpack\ApiSpec\ApiSpecBuilder;
use Baseline\Backpack\Helpers\ControllerHelper;
use Baseline\Backpack\JsonApi\ApiAttributes;
use Baseline\Backpack\JsonApi\JsonApiRequest;
use Baseline\Backpack\JsonApi\JsonApiResource;
use Baseline\Backpack\JsonApi\OperationRequest;
use Baseline\Backpack\Responses\JsonApi\JsonApiResponse;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Log;

/**
 * Shared JSON:API controller behavior: request detection, exposure gates,
 * resource serialization, and common response construction.
 *
 * Operation traits layer on top of this contract:
 * JsonApiListSupport for collection querying, JsonApiShowSupport for single-resource reads,
 * JsonApiWriteSupport for create/update request handling, and JsonApiSecretSupport for secret responses.
 */
trait JsonApiSupport
{
    protected array $apiDocumentationRegistry = [];

    protected function registerApiDocumentation(string $operation, string $documentation): void
    {
        $this->apiDocumentationRegistry[$operation] = $documentation;
    }

    public function apiDocumentation(?string $operation = null): string
    {
        if($operation === null) {
            if(method_exists($this, 'apiCollectionDocumentation')) {
                return $this->apiCollectionDocumentation();
            } else {
                return $this->apiDocumentationRegistry['__collection'] ?? "This API collection allows you to manage " . $this->jsonApiEntityName() . " resources, please see the individual operation documentation for details.";
            }
        }
        return $this->apiDocumentationRegistry[$operation];
    }

    protected function registerApiCollectionDocumentation(string $documentation): void
    {
        $this->apiDocumentationRegistry['__collection'] = $documentation;
    }

    protected function jsonApiEntityName(string $fallback = 'resource'): string
    {
        try {
            if(property_exists($this,'crud') && ($this->crud?->entity_name !== 'entry' && $this->crud?->entity_name !== null)) {
                return $this->crud?->entity_name;
            } elseif (property_exists($this,'basename') && $crudConfig = ControllerHelper::getControllerConfigByBasename($this->basename)) {
                return ($crudConfig['entity_name_strings'] ?? [])[0] ?? $fallback;
            } else {
                return $fallback;
            }
        } catch (\Throwable $e) {
            Log::error("Failed to determine API entity name for controller " . static::class . ": " . $e->getMessage(), ['exception' => $e]);
        }
        return $fallback;
    }

    protected function isJsonApi(): bool
    {
        return JsonApiRequest::isJsonApi();
    }

    protected function not_json_abort(): void
    {
        if (!$this->isJsonApi()) {
            abort(JsonApiResponse::error(
                415,
                'Unsupported Media Type',
                'This operation requires JSON:API.'
            ));
        }
    }

    /** Operation specific allowlist, registered from the operation's setup{Operation}Defaults() method */
    protected array $attributesRegistry = [];
    /** Manual json schema types for registered attributes which are not model columns, by operation then attribute */
    protected array $apiAttributeTypesRegistry = [];

    /**
     * Registers what the api exposes for an operation. $types maps an attribute name to a json schema, for attributes
     * which aren't model columns (or whose column type is not what the api should document), e.g.
     * registerApiAttributes('show', ['name', 'is_archived' => fn($entry) => ...], ['is_archived' => ['type' => 'boolean']])
     * $many says whether the operation returns a list of entries (true) or a single one (false), it defaults to true
     * for 'list' and false for any other operation. It is only used to document the response in the api spec.
     */
    protected function registerApiAttributes(string $operation, array $attributes, array $types = [], ?bool $many = null): void
    {
        $this->attributesRegistry[$operation] = $attributes;
        $this->apiAttributeTypesRegistry[$operation] = $types;
        if ($many !== null) {
            $this->apiCardinalityRegistry[$operation] = $many;
        }
    }

    /** The relationships an operation exposes (relation method => related controller basename), by operation */
    protected array $apiRelationshipsRegistry = [];
    /** @var object[] related controllers (without their constructor) by basename, see jsonApiRelatedController() */
    private array $apiRelatedControllers = [];

    /**
     * Registers the relationships an operation exposes, from its setup{Operation}Defaults() method. Like the attributes this
     * is default deny: a relationship which isn't registered is never returned and can't be included.
     * The key is the relation method on the model, the value the basename of the controller of the related resource,
     * which must opt in to the api and whose registered 'show' attributes are what ?include= returns.
     *
     * registerApiRelationships('show', ['author' => 'user', 'tags' => 'tag'])
     */
    protected function registerApiRelationships(string $operation, array $relationships): void
    {
        foreach ($relationships as $name => $basename) {
            if (!is_string($name) || $name === '' || !preg_match('/^[A-Za-z_]\w*$/', $name)) {
                throw new \InvalidArgumentException(static::class . "::registerApiRelationships('$operation') needs the relation method name as the key (['author' => 'user']), got " . var_export($name, true));
            }
            if (!is_string($basename) || $basename === '') {
                throw new \InvalidArgumentException(static::class . "::registerApiRelationships('$operation') needs the basename of the related controller as the value for '$name', got " . get_debug_type($basename));
            }
        }
        $this->apiRelationshipsRegistry[$operation] = $relationships;
    }

    /** The relationships an operation registered (relation method => related basename), defaults to the current operation */
    public function jsonApiRelationships(?string $operation = null): array
    {
        $operation ??= request()->route()?->getAction('operation');
        return $this->apiRelationshipsRegistry[$operation] ?? [];
    }

    /**
     * What the response needs to know of each registered relationship: type (related basename), many (to-many) and
     * foreign_key (the column holding the related id of a plain belongs to relation, null when it isn't one).
     *
     * @return array<string, array{type: string, many: bool, foreign_key: ?string}>
     */
    protected function jsonApiRelationshipDescriptors(?string $operation = null): array
    {
        $registered = $this->jsonApiRelationships($operation);
        if (!$registered || !isset($this->crud->model)) {
            return [];
        }
        $model = $this->crud->model;
        $descriptors = [];
        foreach ($registered as $name => $basename) {
            $relation = method_exists($model, $name) ? $model->$name() : null;
            if (!$relation instanceof Relation || $relation instanceof MorphTo) {
                throw new \LogicException(static::class . " registers the api relationship '$name' which is not a supported relation of " . get_class($model));
            }
            $this->jsonApiRelatedConfig($basename);
            $descriptors[$name] = [
                'type' => $basename,
                'many' => JsonApiResource::relationIsMany($relation),
                'foreign_key' => $relation instanceof BelongsTo && $relation->getOwnerKeyName() === $relation->getRelated()->getKeyName()
                    ? $relation->getForeignKeyName() : null,
            ];
        }
        return $descriptors;
    }

    /** The crud config of the related controller, which must exist and have opted in to the api */
    private function jsonApiRelatedConfig(string $basename): array
    {
        ControllerHelper::getControllerConfigs();
        $config = ControllerHelper::getControllerConfigByBasename($basename);
        if (!$config || empty($config['controller']['class']) || empty($config['json_api_routes'])) {
            throw new \LogicException(static::class . " registers the api relationship to '$basename', whose controller does not exist or has not opted in with 'json_api_routes' => true");
        }
        return $config;
    }

    /** The related controller, built without its constructor with its defaults run, so its registered attributes are known */
    protected function jsonApiRelatedController(string $basename): object
    {
        if (!isset($this->apiRelatedControllers[$basename])) {
            $class = $this->jsonApiRelatedConfig($basename)['controller']['class'];
            if (!method_exists($class, 'jsonApiIncludedResource')) {
                throw new \LogicException("$class does not support the api, it can't be included");
            }
            $this->apiRelatedControllers[$basename] = (new ApiSpecBuilder())->withDefaults((new \ReflectionClass($class))->newInstanceWithoutConstructor());
        }
        return $this->apiRelatedControllers[$basename];
    }

    /**
     * The resource object of this controller's resource as an included resource of another one: its registered
     * 'show' attributes, without links and relationships.
     */
    public function jsonApiIncludedResource(Model $model, string $basename): array
    {
        $attributes = $this->attributesRegistry['show'] ?? [];
        if ($unsafe = ApiAttributes::unsafe($attributes, $model, static::jsonApiSensitiveAllowlist())) {
            throw new \LogicException(static::class . ' registers sensitive api attributes [' . implode(', ', $unsafe)
                . '], remove them or list them in $crud_config[\'json_api_allow_sensitive\']');
        }
        return $this->jsonApiSparseFields(JsonApiResource::make($model, $basename, $this->jsonApiTransformer(), null, $attributes), $basename);
    }

    /**
     * The relationships requested with ?include=a,b. Only registered relationships can be included (nested paths
     * aren't supported), otherwise the request is answered with a 400, and a token needs the ability to read the related resource.
     *
     * @return string[]
     */
    protected function jsonApiRequestedIncludes(): array
    {
        $include = request()->input('include');
        if ($include === null || $include === '') {
            return [];
        }
        $registered = $this->jsonApiRelationships();
        $names = is_string($include) ? array_values(array_unique(array_filter(array_map('trim', explode(',', $include))))) : [];
        if (!$names) {
            abort(JsonApiResponse::error(400, 'Invalid Include', 'The include parameter must be a comma separated list of relationships', null));
        }
        foreach ($names as $name) {
            if (!array_key_exists($name, $registered)) {
                abort(JsonApiResponse::error(400, 'Invalid Include', "Cannot include '$name'", null));
            }
        }
        $user = backpack_user();
        if ($user && backpack_auth() instanceof \Baseline\Backpack\Auth\BackpackSanctumGuard && backpack_auth()->viaToken()) {
            foreach ($names as $name) {
                if (!$user->tokenCan('jsonapi') && !$user->tokenCan("crud:{$registered[$name]}:show")) {
                    abort(JsonApiResponse::error(403, 'Forbidden', "The token cannot read '{$registered[$name]}' resources", null));
                }
            }
        }
        return $names;
    }

    /**
     * The included resources of the requested relationships of the entries (loaded already), each once.
     *
     * @param iterable<Model|array> $entries
     * @param string[] $includes
     */
    protected function jsonApiIncludedResources(iterable $entries, array $includes): array
    {
        $registered = $this->jsonApiRelationships();
        $included = [];
        foreach ($includes as $name) {
            $basename = $registered[$name];
            foreach ($entries as $entry) {
                if (!$entry instanceof Model || !$entry->relationLoaded($name)) {
                    continue;
                }
                $related = $entry->getRelation($name);
                foreach ($related instanceof Model ? [$related] : ($related ?? []) as $model) {
                    $key = $basename . ':' . $model->getKey();
                    $included[$key] ??= $this->jsonApiRelatedController($basename)->jsonApiIncludedResource($model, $basename);
                }
            }
        }
        return array_values($included);
    }

    /** The form request class of an operation, by operation */
    protected array $apiRequestRegistry = [];

    /**
     * Registers the form request of an operation, from its setup{Operation}Defaults() method. The api spec reads the
     * body of the operation from its rules and the operation validates against it with validateApiRequest(). Not for
     * create and update, which use $this->crud->setValidation().
     *
     * @param class-string<FormRequest> $requestClass
     */
    protected function registerApiRequest(string $operation, string $requestClass): void
    {
        if (in_array($operation, OperationRequest::CRUD_OPERATIONS)) {
            throw new \LogicException("The $operation operation validates with \$this->crud->setValidation(), not registerApiRequest()");
        }
        if (!is_subclass_of($requestClass, FormRequest::class)) {
            throw new \InvalidArgumentException("$requestClass is not a FormRequest");
        }
        $this->apiRequestRegistry[$operation] = $requestClass;
    }

    /** The form request class the operation registered, null if it didn't */
    public function jsonApiRequestClass(?string $operation = null): ?string
    {
        $operation ??= request()->route()?->getAction('operation');
        return $this->apiRequestRegistry[$operation] ?? null;
    }

    /**
     * Validates the current request (the query parameters of a GET, the body of a POST/PUT/PATCH) against the form request the operation registered with registerApiRequest(), and
     * returns the validated input. A JSON:API body is flattened into normal input first (attributes, and
     * relationships as <name>_id), refusing attributes the rules don't know. A document that is not valid is answered
     * with the JSON:API error and a failed validation throws the usual ValidationException.
     *
     * Call it from the operation's method: $input = $this->validateApiRequest();
     */
    protected function validateApiRequest(?string $operation = null): array
    {
        $operation ??= request()->route()?->getAction('operation');
        $class = $this->jsonApiRequestClass($operation)
            ?? throw new \LogicException(static::class . " has no api request registered for '$operation', use registerApiRequest()");
        $formRequest = $class::createFrom(request());
        $formRequest->setContainer(app())->setRedirector(app('redirect'));
        if (in_array(request()->method(), ApiSpecBuilder::BODY_METHODS) && $this->isJsonApi()) {
            $error = JsonApiRequest::mergeInput($this->basename, false, null, OperationRequest::rules($formRequest, $operation));
            if ($error) {
                abort(JsonApiResponse::error($error['status'], 'Invalid Request', $error['detail'], $error['pointer']));
            }
            $formRequest = $class::createFrom(request());
            $formRequest->setContainer(app())->setRedirector(app('redirect'));
        }
        $formRequest->validateResolved();
        return $formRequest->validated();
    }

    /** Whether the operation's resultset is a list (true) or a single entry (false), by operation */
    protected array $apiCardinalityRegistry = [];

    /** Whether the operation returns a list of entries. $many of registerApiAttributes(), default: only 'list' does */
    public function jsonApiOperationIsList(?string $operation = null): bool
    {
        $operation ??= request()->route()?->getAction('operation');
        return $this->apiCardinalityRegistry[$operation] ?? $operation === 'list';
    }

    /** The operations which have registered attributes */
    public function jsonApiOperations(): array
    {
        return array_keys($this->attributesRegistry);
    }

    /** The manual json schema types of an operation's registered attributes, by attribute name */
    public function jsonApiAttributeTypes(?string $operation = null): array
    {
        $operation ??= request()->route()?->getAction('operation');
        return $this->apiAttributeTypesRegistry[$operation] ?? [];
    }

    /**
     * The allowlist of attributes for an operation (defaults to the current request's operation). Empty when the
     * operation hasn't registered any, so only the id is exposed.
     */
    protected function jsonApiAttributes(?string $operation = null): array
    {
        $operation ??= request()->route()?->getAction('operation');
        $attributes = $this->attributesRegistry[$operation] ?? [];
        if (!in_array($operation, ['list', 'create', 'update'], true)
            || !isset($this->basename)
            || !isset($this->crud->model)) {
            return $attributes;
        }

        $modelKey = $this->crud->model->getKeyName();
        $tenantKey = config('tenant.foreign_key');
        $attributeNames = ApiAttributes::names($attributes);
        foreach (array_keys($this->parentInput()) as $field) {
            if ($field === $modelKey || $field === $tenantKey || in_array($field, $attributeNames, true)) {
                continue;
            }
            $attributes[] = $field;
            $attributeNames[] = $field;
        }
        return $attributes;
    }

    /** The value of one of the optional $json_api_* controller properties */
    protected function jsonApiProperty(string $name, mixed $default = null): mixed
    {
        return property_exists($this, $name) ? ($this->$name ?? $default) : $default;
    }

    protected function jsonApiTransformer(): ?object
    {
        $class = $this->jsonApiProperty('json_api_transformer');
        return $class ? new $class() : null;
    }

    /** The attributes the api may expose although they look sensitive, from $crud_config['json_api_allow_sensitive'] */
    public static function jsonApiSensitiveAllowlist(): array
    {
        return isset(static::$crud_config) ? (array)(static::$crud_config['json_api_allow_sensitive'] ?? []) : [];
    }

    /** The exposed attributes which are hidden/sensitive looking and not explicitly allowed */
    protected function jsonApiUnsafeAttributes(Model $model): array
    {
        return ApiAttributes::unsafe($this->jsonApiAttributes(), $model, static::jsonApiSensitiveAllowlist());
    }

    protected function jsonApiGate()
    {
        if ($unsafe = $this->jsonApiUnsafeAttributes($this->crud->model)) {
            throw new \LogicException(static::class . ' registers sensitive api attributes [' . implode(', ', $unsafe)
                . '], remove them or list them in $crud_config[\'json_api_allow_sensitive\']');
        }
        return null;
    }

    /** The api url of this resource: the admin route with the admin prefix swapped for the api prefix */
    protected function jsonApiBaseUrl(): string
    {
        $path = trim(parse_url($this->crud->route, PHP_URL_PATH) ?: '', '/');
        $admin = trim(config('backpack.base.route_prefix', 'admin'), '/');
        $path = preg_replace('%^' . preg_quote($admin, '%') . '(/|$)%', '', $path);
        return url(trim(trim(config('bl-backpack.api.prefix', 'api'), '/') . '/' . $path, '/'));
    }

    /**
     * @param Model|array $entry a model, or an associative array of attributes
     * @param int|string $counter the id used for an array without an 'id' key
     */
    protected function jsonApiResource(Model|array $entry, int|string $counter = 1): array
    {
        $resource = JsonApiResource::make($entry, $this->basename, $this->jsonApiTransformer(), $this->jsonApiBaseUrl(), $this->jsonApiAttributes(), $counter, $this->jsonApiRelationshipDescriptors());
        return $this->jsonApiSparseFields($resource);
    }

    /** Same transformer and attribute restriction as a model; the array's keys act as its attributes. */
    protected function jsonApiArrayResource(array $entry, int|string $counter = 1): array
    {
        return $this->jsonApiResource($entry, $counter);
    }

    /** fields[type]=a,b limits the attributes and relationships of a resource of that type (default: this controller's) */
    protected function jsonApiSparseFields(array $resource, ?string $type = null): array
    {
        $fields = request()->input('fields.' . ($type ?? $this->basename));
        if ($fields) {
            $allowed = array_flip(explode(',', $fields));
            $resource['attributes'] = (object)array_intersect_key((array)$resource['attributes'], $allowed);
            if (isset($resource['relationships'])) {
                $resource['relationships'] = array_intersect_key($resource['relationships'], $allowed);
                if (!$resource['relationships']) {
                    unset($resource['relationships']);
                }
            }
        }
        return $resource;
    }

    /**
     * Single entry response. For a collection use jsonApiCollectionEntriesResponse().
     */
    protected function jsonApiEntryResponse(Model|array|null $entry, int $status = 200)
    {
        if ($error = $this->jsonApiGate()) {
            return $error;
        }
        if (!$entry) {
            return JsonApiResponse::error(500, 'Server Error', 'The entry could not be loaded');
        }
        $id = $entry instanceof Model ? $entry->getKey() : ($entry['id'] ?? 1);
        $headers = $status == 201 ? ['Location' => $this->jsonApiBaseUrl() . '/' . $id] : [];
        $includes = $this->jsonApiRequestedIncludes();
        if ($includes && $entry instanceof Model) {
            $entry->loadMissing($includes);
        }
        $document = ['data' => $this->jsonApiResource($entry)];
        if ($includes) {
            $document['included'] = $this->jsonApiIncludedResources([$entry], $includes);
        }
        return JsonApiResponse::document($document, $status, $headers);
    }

    /**
     * Collection response. Each item is a Model (id is its key) or an associative array (id is its 'id' key,
     * or its position when there is none).
     *
     * @param iterable<Model|array> $entries
     */
    protected function jsonApiCollectionEntriesResponse(iterable $entries, int $status = 200)
    {
        if ($error = $this->jsonApiGate()) {
            return $error;
        }
        $entries = is_array($entries) ? $entries : iterator_to_array($entries, false);
        $includes = $this->jsonApiRequestedIncludes();
        if ($includes) {
            (new EloquentCollection(array_filter($entries, fn($entry) => $entry instanceof Model)))->loadMissing($includes);
        }
        $data = [];
        $position = 1;
        foreach ($entries as $entry) {
            $data[] = $this->jsonApiResource($entry, $position++);
        }
        $document = ['data' => $data];
        if ($includes) {
            $document['included'] = $this->jsonApiIncludedResources($entries, $includes);
        }
        return JsonApiResponse::document($document, $status);
    }
}
