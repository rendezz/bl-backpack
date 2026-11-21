<?php

namespace Baseline\Backpack\Controller\JsonApi;

use Baseline\Backpack\ApiSpec\ApiSpecBuilder;
use Baseline\Backpack\Helpers\ControllerHelper;
use Baseline\Backpack\Helpers\JsonApi\ApiAttributesHelper;
use Baseline\Backpack\Helpers\JsonApi\JsonApiRequestHelper;
use Baseline\Backpack\Helpers\JsonApi\JsonApiResourceHelper;
use Baseline\Backpack\Helpers\JsonApi\OperationRequestHelper;
use Baseline\Backpack\Resources\ApiAttributesResource;
use Baseline\Backpack\Responses\JsonApi\JsonApiResponse;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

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

    /** @param string|string[] $operation one operation or a list of operations which share the documentation */
    protected function registerApiDocumentation(string|array $operation, string $documentation): void
    {
        if (is_array($operation)) {
            foreach ($this->jsonApiOperationList($operation, 'registerApiDocumentation') as $name) {
                $this->registerApiDocumentation($name, $documentation);
            }
            return;
        }
        $this->apiDocumentationRegistry[$operation] = $documentation;
    }

    /** The operations of a register method given as a list, which must not be empty and only hold operation names */
    private function jsonApiOperationList(array $operations, string $method): array
    {
        if (!$operations || array_filter($operations, fn($name) => !is_string($name) || $name === '')) {
            throw new \InvalidArgumentException(static::class . "::$method() needs an operation name or a non-empty list of operation names");
        }
        return $operations;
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
        return JsonApiRequestHelper::isJsonApi();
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

    /** Operation specific allowlist (attribute names), registered from the operation's setup{Operation}Defaults() method */
    /**
     * What each operation exposes, registered from its setup{Operation}Defaults() method, by operation: 'attributes' (the
     * allowlist of attribute names), 'resource' (the ApiAttributesResource building the values, null for an array),
     * 'types' (manual json schema types of attributes which are not model columns) and 'many' (whether it returns a list)
     */
    protected array $apiAttributeRegistry = [];

    /** What an operation registered with registerApiAttributes(), defaults to the current operation */
    protected function jsonApiRegistered(?string $operation = null): array
    {
        $operation ??= request()->route()?->getAction('operation');
        return $this->apiAttributeRegistry[$operation]
            ?? ['attributes' => [], 'resource' => null, 'types' => [], 'many' => null];
    }

    /**
     * Registers what the api exposes for an operation, either as an array or as an ApiAttributesResourceHelper. An array maps
     * attribute names to either a model column name or a computed value (Closure or literal), e.g.
     * registerApiAttributes('show', ['name', 'is_archived' => fn($entry) => ...], ['is_archived' => ['type' => 'boolean']])
     * A resource lists its names with exposedAttributes() and builds the values with toArray(), so it can be reused for
     * documentation and to limit what is exposed. $types maps an attribute name to a json schema, for attributes
     * which aren't model columns (or whose column type is not what the api should document), e.g. computed ones.
     * $many says whether the operation returns a list of entries (true) or a single one (false), it defaults to true
     * for 'list' and false for any other operation. It is only used to document the response in the api spec.
     */
    protected function registerApiAttributes(string|array $operation, array|ApiAttributesResource $attributes, array $types = [], ?bool $many = null): void
    {
        if (is_array($operation)) {
            foreach ($this->jsonApiOperationList($operation, 'registerApiAttributes') as $name) {
                $this->registerApiAttributes($name, $attributes, $types, $many);
            }
            return;
        }
        $resource = null;
        if ($attributes instanceof ApiAttributesResource) {
            $names = $attributes->exposedAttributes();
            if (array_filter($names, fn($name) => !is_string($name))) {
                throw new \InvalidArgumentException(static::class . "::registerApiAttributes('$operation') needs exposedAttributes() of " . get_class($attributes) . ' to return attribute names only');
            }
            $resource = $attributes;
            $attributes = $names;
        }
        // without $many, the cardinality registered before is kept
        $many ??= $this->apiAttributeRegistry[$operation]['many'] ?? null;
        $this->apiAttributeRegistry[$operation] = [
            'attributes' => $attributes,
            'resource' => $resource,
            'types' => $types,
            'many' => $many,
        ];
    }

    /** The relationships an operation exposes (snake_case name => related controller basename), by operation */
    protected array $apiRelationshipsRegistry = [];
    /** The relation method for each exposed relationship name, by operation then relationship name */
    protected array $apiRelationshipMethodsRegistry = [];
    /** The eager load builder (closure receiving the relation query) of each exposed relationship name, by operation */
    protected array $apiRelationshipBuildersRegistry = [];
    /** @var object[] related controllers (without their constructor) by basename, see jsonApiRelatedController() */
    private array $apiRelatedControllers = [];

    /**
     * Registers the relationships an operation exposes, from its setup{Operation}Defaults() method. Like the attributes this
     * is default deny: a relationship which isn't registered is never returned and can't be included.
     * The key is the relation method on the model, the value the basename of the controller of the related resource,
     * which must opt in to the api and whose registered 'show' attributes are what ?include= returns.
     *
     * registerApiRelationships('show', ['author' => 'user', 'tags' => 'tag'])
     *
     * A polymorphic MorphTo relation has no single related controller: the value is a map of morph alias (or model class) =>
     * related controller basename, one entry for each type it may point at.
     *
     * registerApiRelationships('show', ['commentable' => ['post' => 'post', 'video' => 'video']])
     *
     * A relation can be registered as a hash to constrain its eager load (?include=) with a 'builder' closure, which receives
     * the relation query. It only constrains the related rows, not the entries. Not for a MorphTo or a model method.
     *
     * registerApiRelationships('show', ['posts' => ['controller' => 'post', 'builder' => fn ($query) => $query->withTrashed()]])
     */
    protected function registerApiRelationships(string|array $operation, array $relationships): void
    {
        if (is_array($operation)) {
            foreach ($this->jsonApiOperationList($operation, 'registerApiRelationships') as $name) {
                $this->registerApiRelationships($name, $relationships);
            }
            return;
        }
        $normalized = [];
        $methods = [];
        $builders = [];
        foreach ($relationships as $name => $basename) {
            if (!is_string($name) || $name === '' || !preg_match('/^[A-Za-z_]\w*$/', $name)) {
                throw new \InvalidArgumentException(static::class . "::registerApiRelationships('$operation') needs the relation method name as the key (['author' => 'user']), got " . var_export($name, true));
            }
            $builder = null;
            if (is_array($basename) && self::isRelationHash($basename)) {
                if (!is_string($basename['controller']) || $basename['controller'] === '') {
                    throw new \InvalidArgumentException(static::class . "::registerApiRelationships('$operation') needs the basename of the related controller as 'controller' for '$name'");
                }
                if (isset($basename['builder']) && !$basename['builder'] instanceof \Closure) {
                    throw new \InvalidArgumentException(static::class . "::registerApiRelationships('$operation') needs a closure as 'builder' for '$name', got " . get_debug_type($basename['builder']));
                }
                $builder = $basename['builder'] ?? null;
                $basename = $basename['controller'];
            }
            if (is_array($basename)) {
                foreach ($basename as $morphKey => $morphBasename) {
                    if (!is_string($morphKey) || $morphKey === '' || !is_string($morphBasename) || $morphBasename === '') {
                        throw new \InvalidArgumentException(static::class . "::registerApiRelationships('$operation') needs a map of morph alias => related controller basename as the value for '$name'");
                    }
                }
                if (!$basename) {
                    throw new \InvalidArgumentException(static::class . "::registerApiRelationships('$operation') needs at least one related controller for '$name'");
                }
            } elseif (!is_string($basename) || $basename === '') {
                throw new \InvalidArgumentException(static::class . "::registerApiRelationships('$operation') needs the basename of the related controller as the value for '$name', got " . get_debug_type($basename));
            }

            $relationshipName = Str::snake($name);
            if (isset($methods[$relationshipName]) && $methods[$relationshipName] !== $name) {
                throw new \InvalidArgumentException(static::class . "::registerApiRelationships('$operation') maps both '{$methods[$relationshipName]}' and '$name' to '$relationshipName'; relationship names must be unique after snake_case conversion");
            }

            $normalized[$relationshipName] = $basename;
            $methods[$relationshipName] = $name;
            if ($builder !== null) {
                $builders[$relationshipName] = $builder;
            }
        }
        $this->apiRelationshipsRegistry[$operation] = $normalized;
        $this->apiRelationshipMethodsRegistry[$operation] = $methods;
        $this->apiRelationshipBuildersRegistry[$operation] = $builders;
    }

    /** Whether a registered value is the hash form of a relationship ('controller' and optional 'builder'), not a MorphTo map */
    private static function isRelationHash(array $value): bool
    {
        return array_key_exists('controller', $value) && array_diff(array_keys($value), ['controller', 'builder']) === [];
    }

    /** Applies the eager load builder of a relationship to its query, returns the query */
    protected function jsonApiApplyBuilder($relation, ?\Closure $builder)
    {
        if ($builder !== null) {
            $builder($relation);
        }
        return $relation;
    }

    /** The relationships an operation registered (snake_case relationship name => related basename, or morph key => basename for a MorphTo), defaults to the current operation */
    public function jsonApiRelationships(?string $operation = null): array
    {
        $operation ??= request()->route()?->getAction('operation');
        return $this->apiRelationshipsRegistry[$operation] ?? [];
    }

    /** The relation method by exposed relationship name, defaults to current operation */
    protected function jsonApiRelationshipMethods(?string $operation = null): array
    {
        $operation ??= request()->route()?->getAction('operation');
        return $this->apiRelationshipMethodsRegistry[$operation] ?? [];
    }

    /** The eager load builders by exposed relationship name, defaults to current operation */
    protected function jsonApiRelationshipBuilders(?string $operation = null): array
    {
        $operation ??= request()->route()?->getAction('operation');
        return $this->apiRelationshipBuildersRegistry[$operation] ?? [];
    }

    /**
     * What the response needs to know of each registered relationship: type (related exposed type), many (to-many),
     * foreign_key (the column holding the related id of a plain belongs to relation, null when it isn't one) and
     * kind ('relation' loaded by the query, or 'method' for a model method which isn't a relation, see JsonApiResourceHelper::describeRelation()).
     *
     * A MorphTo relation has no single 'type': 'types' maps each of its morph keys to the exposed type of its related controller.
     * 'builder' is the eager load closure of an Eloquent relation (null when there is none).
     *
     * @return array<string, array{type: ?string, many: bool, foreign_key: ?string, kind: string, method: string, builder: ?\Closure, morph?: array, types?: array<string, string>}>
     */
    protected function jsonApiRelationshipDescriptors(?string $operation = null): array
    {
        $registered = $this->jsonApiRelationships($operation);
        $methods = $this->jsonApiRelationshipMethods($operation);
        $builders = $this->jsonApiRelationshipBuilders($operation);
        if (!$registered || !isset($this->crud->model)) {
            return [];
        }
        $model = $this->crud->model;
        $descriptors = [];
        foreach ($registered as $name => $basename) {
            $method = $methods[$name] ?? $name;
            $descriptor = JsonApiResourceHelper::describeRelation($model, $method);
            $builder = $builders[$name] ?? null;
            if ($builder !== null && ($descriptor['kind'] === 'method' || isset($descriptor['morph']))) {
                throw new \LogicException(get_class($model) . "::$method() can't have an eager load 'builder' registered for the api, it is only supported for an Eloquent relation (not a MorphTo or a model method)");
            }
            if (is_array($basename) !== isset($descriptor['morph'])) {

                throw new \LogicException(get_class($model) . "::$method() is registered for the api "
                    . (is_array($basename) ? "with a map of types but is not a MorphTo relation" : "with a single related controller but is a MorphTo relation, register a map of morph alias => controller basename"));
            }
            if (is_array($basename)) {
                $types = [];
                foreach ($basename as $morphKey => $morphBasename) {
                    $types[$morphKey] = $this->jsonApiRelatedType($morphBasename);
                }
                $descriptors[$name] = $descriptor + ['type' => null, 'types' => $types, 'method' => $method, 'builder' => null];
                continue;
            }
            $descriptors[$name] = $descriptor + ['type' => $this->jsonApiRelatedType($basename), 'method' => $method, 'builder' => $builder];
        }
        return $descriptors;
    }

    /** The JSON:API type exposed by the controller behind a related basename */
    private function jsonApiRelatedType(string $basename): string
    {
        $relatedController = $this->jsonApiRelatedController($basename);
        $type = method_exists($relatedController, 'jsonApiExposedType')
            ? (string)$relatedController->jsonApiExposedType('show')
            : $basename;
        return $type !== '' ? $type : $basename;
    }

    /** The distinct related controller basenames of a registered relationship, one for a plain relation, one per type for a MorphTo */
    protected function jsonApiRelatedBasenames(string|array $related): array
    {
        return array_values(array_unique((array)$related));
    }

    /** The basename of the controller exposing a related model of a registered relationship, null when a MorphTo doesn't map its type */
    protected function jsonApiRelatedBasenameOf(string|array $related, Model $model): ?string
    {
        if (!is_array($related)) {
            return $related;
        }
        $key = JsonApiResourceHelper::morphMapKeyOf($model, $related);
        return $key === null ? null : $related[$key];
    }

    /** The first related basename the token of the current user may not read, null when it may read them all (or isn't a token) */
    protected function jsonApiUnreadableRelated(string|array $related): ?string
    {
        $user = backpack_user();
        if (!$user || !(backpack_auth() instanceof \Baseline\Backpack\Auth\BackpackSanctumGuard) || !backpack_auth()->viaToken() || $user->tokenCan('jsonapi')) {
            return null;
        }
        foreach ($this->jsonApiRelatedBasenames($related) as $basename) {
            if (!$user->tokenCan("crud:{$basename}:show")) {
                return $basename;
            }
        }
        return null;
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
            $related = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
            if (property_exists($related, 'basename')) {
                // the constructor normally sets it, it names the resource type of the included resources
                $related->basename = $basename;
            }
            $this->apiRelatedControllers[$basename] = (new ApiSpecBuilder())->withDefaults($related);
        }
        return $this->apiRelatedControllers[$basename];
    }

    /**
     * The resource object of this controller's resource as an included resource of another one: its registered
     * 'show' attributes, without links and relationships.
     */
    public function jsonApiIncludedResource(Model $model, string $basename): array
    {
        $registered = $this->jsonApiRegistered('show');
        $attributes = $registered['attributes'];
        if ($unsafe = ApiAttributesHelper::unsafe($attributes, $model, static::jsonApiSensitiveAllowlist())) {
            throw new \LogicException(static::class . ' registers sensitive api attributes [' . implode(', ', $unsafe)
                . '], remove them or list them in $crud_config[\'json_api_allow_sensitive\']');
        }
        $allowed = $registered['resource'] ?? $attributes;
        $type = $this->jsonApiExposedType('show');
        return $this->jsonApiSparseFields(JsonApiResourceHelper::make($model, $type, $this->jsonApiTransformer(), null, $allowed), $type);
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
        $methods = $this->jsonApiRelationshipMethods();
        $names = is_string($include) ? array_values(array_unique(array_filter(array_map('trim', explode(',', $include))))) : [];
        if (!$names) {
            abort(JsonApiResponse::error(400, 'Invalid Include', 'The include parameter must be a comma separated list of relationships', null));
        }
        foreach ($names as $name) {
            if (!array_key_exists($name, $registered)) {
                abort(JsonApiResponse::error(400, 'Invalid Include', "Cannot include '$name'", null));
            }
        }
        foreach ($names as $name) {
            if ($denied = $this->jsonApiUnreadableRelated($registered[$name])) {
                abort(JsonApiResponse::error(403, 'Forbidden', "The token cannot read '$denied' resources", null));
            }
        }
        // Convert exposed include names to relation methods so Eloquent can eager load correctly.
        foreach ($names as $index => $name) {
            $names[$index] = $methods[$name] ?? $name;
        }
        return $names;
    }

    /**
     * Splits the requested includes (relation methods) into the relations the query eager loads and the methods which
     * aren't relations, which are called per entry (see jsonApiLoadMethodIncludes()).
     *
     * @param string[] $includes
     * @return array{0: string[], 1: string[]} [relations, methods]
     */
    protected function jsonApiSplitIncludes(array $includes): array
    {
        $byMethod = [];
        foreach ($this->jsonApiRelationshipDescriptors() as $descriptor) {
            $byMethod[$descriptor['method']] = $descriptor;
        }
        $relations = [];
        $methods = [];
        foreach ($includes as $method) {
            $descriptor = $byMethod[$method] ?? null;
            if (($descriptor['kind'] ?? null) === 'method') {
                $methods[] = $method;
            } elseif ($descriptor['builder'] ?? null) {
                $relations[$method] = $descriptor['builder'];
            } else {
                $relations[] = $method;
            }
        }
        return [$relations, $methods];
    }

    /**
     * Calls the requested model methods which aren't relations, once per entry, so they are loaded like a relation.
     *
     * @param iterable<Model|array> $entries
     * @param string[] $methods
     */
    protected function jsonApiLoadMethodIncludes(iterable $entries, array $methods): void
    {
        foreach ($entries as $entry) {
            if (!$entry instanceof Model) {
                continue;
            }
            foreach ($methods as $method) {
                JsonApiResourceHelper::loadMethodRelation($entry, $method);
            }
        }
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
        $methods = array_flip($this->jsonApiRelationshipMethods());
        $included = [];
        foreach ($includes as $method) {
            $name = $methods[$method] ?? Str::snake($method);
            if (!isset($registered[$name])) {
                continue;
            }
            $related = $registered[$name];
            foreach ($entries as $entry) {
                if (!$entry instanceof Model || !$entry->relationLoaded($method)) {
                    continue;
                }
                $loaded = $entry->getRelation($method);
                foreach ($loaded instanceof Model ? [$loaded] : ($loaded ?? []) as $model) {
                    $basename = $this->jsonApiRelatedBasenameOf($related, $model);
                    if ($basename === null) {
                        continue;
                    }
                    $key = $basename . ':' . $model->getKey();
                    $included[$key] ??= $this->jsonApiRelatedController($basename)->jsonApiIncludedResource($model, $basename);
                }
            }
        }
        return array_values($included);
    }

    /** The form request class and the optional JSON:API type of its request document, by operation: ['class' => ..., 'type' => ?string] */
    protected array $apiRequestRegistry = [];

    /**
     * Registers the form request of an operation, from its setup{Operation}Defaults() method. The api spec reads the
     * body of the operation from its rules and the operation validates against it with validateApiRequest(). Not for
     * create and update, which use $this->crud->setValidation().
     *
     * $type is the JSON:API type the request document must use, it overrides the controller basename when set.
     *
     * @param class-string<FormRequest> $requestClass
     */
    protected function registerApiRequest(string|array $operation, string $requestClass, ?string $type = null): void
    {
        if (is_array($operation)) {
            foreach ($this->jsonApiOperationList($operation, 'registerApiRequest') as $name) {
                $this->registerApiRequest($name, $requestClass, $type);
            }
            return;
        }
        if (in_array($operation, OperationRequestHelper::CRUD_OPERATIONS)) {
            throw new \LogicException("The $operation operation validates with \$this->crud->setValidation(), not registerApiRequest()");
        }
        if (!is_subclass_of($requestClass, FormRequest::class)) {
            throw new \InvalidArgumentException("$requestClass is not a FormRequest");
        }
        if ($type !== null && trim($type) === '') {
            throw new \InvalidArgumentException(static::class . "::registerApiRequest('$operation') needs a non-empty type");
        }
        $this->apiRequestRegistry[$operation] = ['class' => $requestClass, 'type' => $type];
    }

    /** The form request class the operation registered, null if it didn't */
    public function jsonApiRequestClass(?string $operation = null): ?string
    {
        $operation ??= request()->route()?->getAction('operation');
        return $this->apiRequestRegistry[$operation]['class'] ?? null;
    }

    /** The JSON:API type of the request document of an operation: its registered type, else the controller basename */
    public function jsonApiRequestType(?string $operation = null): string
    {
        $operation ??= request()->route()?->getAction('operation');
        return $this->apiRequestRegistry[$operation]['type'] ?? ($this->basename ?? 'resource');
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
            $error = JsonApiRequestHelper::mergeInput(
                $this->jsonApiRequestType($operation),
                false,
                null,
                OperationRequestHelper::rules($formRequest, $operation),
                [],
                JsonApiRequestHelper::inputFormatOf($formRequest)
            );
            if ($error) {
                abort(JsonApiResponse::error($error['status'], 'Invalid Request', $error['detail'], $error['pointer']));
            }
            $formRequest = $class::createFrom(request());
            $formRequest->setContainer(app())->setRedirector(app('redirect'));
        }
        $formRequest->validateResolved();
        return $formRequest->validated();
    }

    /** Whether the operation returns a list of entries. $many of registerApiAttributes(), default: only 'list' does */
    public function jsonApiOperationIsList(?string $operation = null): bool
    {
        $operation ??= request()->route()?->getAction('operation');
        return $this->jsonApiRegistered($operation)['many'] ?? $operation === 'list';
    }

    /** The operations which have registered attributes */
    public function jsonApiOperations(): array
    {
        return array_keys($this->apiAttributeRegistry);
    }

    /** The manual json schema types of an operation's registered attributes, by attribute name */
    public function jsonApiAttributeTypes(?string $operation = null): array
    {
        $operation ??= request()->route()?->getAction('operation');
        return $this->jsonApiRegistered($operation)['types'];
    }

    /**
     * The allowlist of attributes for an operation (defaults to the current request's operation). Empty when the
     * operation hasn't registered any, so only the id is exposed.
     */
    protected function jsonApiAttributes(?string $operation = null): array
    {
        $operation ??= request()->route()?->getAction('operation');
        $attributes = $this->jsonApiRegistered($operation)['attributes'];
        if (!in_array($operation, ['list', 'create', 'update'], true)
            || !isset($this->basename)
            || !isset($this->crud->model)) {
            return $attributes;
        }

        $modelKey = self::$crud_config['model']::getModel()->getKeyName();
//        $modelKey = $this->crud->model->getKeyName();
        $tenantKey = config('tenant.foreign_key');
        $attributeNames = ApiAttributesHelper::names($attributes);
        foreach (array_keys($this->parentInput()) as $field) {
            if ($field === $modelKey || $field === $tenantKey || in_array($field, $attributeNames, true)) {
                continue;
            }
            $attributes[] = $field;
            $attributeNames[] = $field;
        }
        return $attributes;
    }

    /** The attribute resource registered for an operation (defaults to the current request's operation), null for an array */
    protected function jsonApiAttributeResource(?string $operation = null): ?ApiAttributesResource
    {
        $operation ??= request()->route()?->getAction('operation');
        return $this->jsonApiRegistered($operation)['resource'];
    }

    /** The JSON:API type exposed for an operation, defaults to controller basename when no ApiAttributesResourceHelper defines one */
    public function jsonApiExposedType(?string $operation = null): string
    {
        $type = $this->jsonApiAttributeResource($operation)?->exposedType() ?? ($this->basename ?? 'resource');
        return is_string($type) && $type !== '' ? $type : ($this->basename ?? 'resource');
    }

    /** The value of one of the optional json_api_* settings, read from $crud_config first, then from a controller property */
    protected function jsonApiProperty(string $name, mixed $default = null): mixed
    {
        if (isset(static::$crud_config) && array_key_exists($name, static::$crud_config) && static::$crud_config[$name] !== null) {
            return static::$crud_config[$name];
        }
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
        return ApiAttributesHelper::unsafe($this->jsonApiAttributes(), $model, static::jsonApiSensitiveAllowlist());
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
        $allowed = $this->jsonApiAttributeResource() ?? $this->jsonApiAttributes();
        $type = $this->jsonApiExposedType();
        $resource = JsonApiResourceHelper::make($entry, $type, $this->jsonApiTransformer(), $this->jsonApiBaseUrl(), $allowed, $counter, $this->jsonApiRelationshipDescriptors());
        return $this->jsonApiSparseFields($resource, $type);
    }

    /** Same transformer and attribute restriction as a model; the array's keys act as its attributes. */
    protected function jsonApiArrayResource(array $entry, int|string $counter = 1): array
    {
        return $this->jsonApiResource($entry, $counter);
    }

    /** fields[type]=a,b limits the attributes and relationships of a resource of that type (default: exposed type) */
    protected function jsonApiSparseFields(array $resource, ?string $type = null): array
    {
        $fields = request()->input('fields.' . ($type ?? $this->jsonApiExposedType()));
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
        [$relations, $methods] = $this->jsonApiSplitIncludes($includes);
        if ($entry instanceof Model) {
            $entry->loadMissing($relations);
            $this->jsonApiLoadMethodIncludes([$entry], $methods);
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
        [$relations, $methods] = $this->jsonApiSplitIncludes($includes);
        (new EloquentCollection(array_filter($entries, fn($entry) => $entry instanceof Model)))->loadMissing($relations);
        $this->jsonApiLoadMethodIncludes($entries, $methods);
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
