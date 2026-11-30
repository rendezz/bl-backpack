<?php

namespace Baseline\Backpack\ApiSpec;

use Backpack\CRUD\CrudManager;
use Baseline\Backpack\Controller\ApiAuthController;
use Baseline\Backpack\Controller\McpController;
use Baseline\Backpack\Helpers\ControllerHelper;
use Baseline\Backpack\Helpers\JsonApi\JsonApiRequestHelper;
use Baseline\Backpack\Helpers\JsonApi\JsonApiResourceHelper;
use Baseline\Backpack\Helpers\JsonApi\OperationRequestHelper;
use Baseline\Backpack\Requests\CreateUpdateRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

/**
 * Inspects the bl-backpack.api.* routes and their controllers and returns a neutral description of the api,
 * which the OpenApiRenderer and PostmanRenderer turn into documents.
 *
 * Result:
 *  - auth_documentation: markdown documenting the auth endpoints, or null
 *  - global_documentation: markdown documenting the whole api (bl-backpack.api.global_documentation), or null
 *  - auth_example: the example custom attributes registered with ApiAuthController::registerAuthAttributes (added to the login and refresh responses)
 *  - oauth:     null unless bl-backpack.api.oauth.enabled, otherwise scopes (name => description), registration (bool) and endpoints (name => name, method, uri, route; names: resource_metadata, server_metadata, register, authorize, token, userinfo, mcp)
 *  - token_key: the key holding the bearer token in the login and refresh responses (bl-backpack.api.token_key)
 *  - resources: by basename: endpoints, types (the JSON:API types its operations expose), attributes (name => json schema, the union of what its operations expose), relationships (name => type, many; the union of what its operations expose), create/update (name => field, null if unknown)
 *  - variable_prefix: the prefix of the variables the renderers generate (the constructor argument)
 *  - blocked:   names of the routes the api refuses (a secret without opt in)
 *  - warnings:  what could not be inspected
 *
 * An endpoint is: name, route, method, uri, parameters (route parameters), operation, basename, docs (url or null),
 * documentation (markdown or null), and for an endpoint with an operation: attributes (name => json schema, what that
 * operation registered), many (whether its resultset is a list or a single entry) and, when the operation registered a
 * form request, fields (the request input, like a resource's create/update: a body for POST/PUT/PATCH, query parameters otherwise)
 * An endpoint with an operation also has type (the JSON:API resource type that operation exposes, it may differ per operation).
 * A resource also has docs: the url of its documentation (or null), and documentation (markdown or null)
 *
 * Documentation links are resolved by docsUrl(): the controller's apiDocs(), then bl-backpack.api.docs.links, then the
 * bl-backpack.api.docs.url template. Embedded Markdown is read from route metadata populated by the operation
 * setup methods, with apiDocumentation() as the fallback for custom controllers.
 * A field is: name, schema, required, kind ('attribute' | 'to-one'), relation (the relationship name for to-one)
 */
class ApiSpecBuilder
{
    public const PREFIX = 'bl-backpack.api.';
    /** The default prefix of the variables the renderers generate */
    public const VARIABLE_PREFIX = 'bl_backpack_';
    /** The methods which carry the fields of a form request as a body, the others carry them as query parameters */
    public const BODY_METHODS = ['POST', 'PUT', 'PATCH'];
    /** an operation name without a setupXxxOperation(), see formRequestClass() */
    private const NEUTRAL_OPERATION = 'api_spec';

    /** @var object[] controller instances (without their constructor) by class, used to inspect the api declarations */
    private array $controllers = [];

    /** @param string $variablePrefix prefix of the variables the renderers generate, e.g. bl_backpack_ (bl_backpack_base_url) */
    public function __construct(private readonly string $variablePrefix = self::VARIABLE_PREFIX)
    {
    }
    private array $warnings = [];
    /** @var array<string, array|null> the fields by "class:operation" */
    private array $fieldCache = [];
    /** @var array<string, string|null> the form request class each controller sets up, by controller class */
    private array $formRequests = [];

    public function build(): array
    {
        $routes = collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn(Route $route) => Str::startsWith((string)$route->getName(), self::PREFIX))
            ->sortBy(fn(Route $route) => $route->uri());
        $spec = ['variable_prefix' => $this->variablePrefix, 'auth' => [], 'auth_documentation' => null, 'global_documentation' => self::globalDocumentation(), 'auth_example' => ApiAuthController::authAttributesExample(), 'token_key' => ApiAuthController::tokenKey(), 'oauth' => $this->oauth(), 'resources' => [], 'blocked' => [], 'warnings' => []];
        foreach ($routes as $route) {
            if ($this->isBlocked($route)) {
                $spec['blocked'][] = $route->getName();
                continue;
            }
            $suffix = Str::after($route->getName(), self::PREFIX);
            if (in_array($suffix, ['login', 'logout', 'refresh', 'userinfo'])) {
                $spec['auth_documentation'] ??= $route->getAction('api_collection_documentation')
                    ?: $this->controllerDocumentation($route);
                $spec['auth'][] = $this->endpoint($route, $suffix, null);
                continue;
            }
            [$basename, $name] = array_pad(explode('.', $suffix, 2), 2, $suffix);
            $resource = &$spec['resources'][$basename];
            $resource ??= [
                'endpoints' => [],
                'types' => [],
                'attributes' => [],
                'relationships' => [],
                'update' => null,
                'create' => null,
                'request_formats' => [],
                'docs' => $this->docsUrl($route, $basename, null, null),
                'documentation' => $route->getAction('api_collection_documentation')
                    ?: $this->controllerDocumentation($route),
            ];
            $endpoint = $this->endpoint($route, $name, $basename);
            if ($endpoint['operation'] !== null) {
                $endpoint['type'] = $this->resourceType($route, $basename, $endpoint['operation']);
                $endpoint['attributes'] = $this->attributes($route, $basename);
                $endpoint['relationships'] = $this->relationships($route, $basename);
                $endpoint['many'] = $this->isList($route, $endpoint['operation']);
                if ($endpoint['operation'] === 'related') {
                    // the related resources are those of the related controller, not of this one
                    $relation = $this->relationships($route, $basename, 'show')[$route->getAction('api_relation')] ?? null;
                    $endpoint['type'] = $relation['type'] ?? $basename;
                    $endpoint['types'] = $relation['types'] ?? [$endpoint['type']];
                    $endpoint['many'] = $relation['many'] ?? false;
                    $endpoint['attributes'] = [];
                    $endpoint['relationships'] = [];
                }
                $endpoint['request_format'] = $this->requestFormat($route, $endpoint['operation']);
                if ($this->registeredRequest($route, $endpoint['operation'])) {
                    $endpoint['request_type'] = $this->requestType($route, $basename, $endpoint['operation']);
                    $endpoint['fields'] = $this->operationFields($route, $endpoint['operation']);
                    foreach ($endpoint['fields'] ?? [] as $fieldName => $field) {
                        if (($field['kind'] ?? null) === 'to-one' && isset($field['relation'], $endpoint['relationships'][$field['relation']]['type'])) {
                            $endpoint['fields'][$fieldName]['resource_type'] = $endpoint['relationships'][$field['relation']]['type'];
                        }
                    }
                }
                // each operation may expose its own type, so the resource lists all of them
                if ($endpoint['operation'] !== 'related' && !in_array($endpoint['type'], $resource['types'], true)) {
                    $resource['types'][] = $endpoint['type'];
                }
            }
            $resource['endpoints'][] = $endpoint;
            if ($endpoint['operation'] == 'create' && $resource['create'] === null) {
                $resource['create'] = $endpoint['fields'] ?? $this->operationFields($route, 'create');
            }
            if ($endpoint['operation'] == 'update' && $resource['update'] === null) {
                $resource['update'] = $endpoint['fields'] ?? $this->operationFields($route, 'update');
            }
            if (in_array($endpoint['operation'], ['create', 'update'], true)) {
                $resource['request_formats'][$endpoint['operation']] ??= $endpoint['request_format'];
            }
            $resource['attributes'] += $endpoint['attributes'] ?? [];
            $resource['relationships'] = array_replace($resource['relationships'], $endpoint['relationships'] ?? []);
            unset($resource);
        }
        ksort($spec['resources']);
        $spec['warnings'] = array_values(array_unique($this->warnings));
        return $spec;
    }

    /**
     * The global api documentation from bl-backpack.api.global_documentation: a view name, a markdown file path or markdown text.
     * Used by the OpenAPI and Postman descriptions and the MCP server instructions.
     */
    public static function globalDocumentation(): ?string
    {
        $value = config('bl-backpack.api.global_documentation');
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        if (View::exists($value)) {
            return trim(View::make($value)->render()) ?: null;
        }
        if (is_file($value) && is_readable($value)) {
            return trim((string)file_get_contents($value)) ?: null;
        }
        return trim($value);
    }

    /** The OAuth and MCP endpoints, null when OAuth is disabled */
    private function oauth(): ?array
    {
        if (!config('bl-backpack.api.oauth.enabled')) {
            return null;
        }
        $names = [
            'resource_metadata' => 'bl-backpack.oauth.metadata.resource',
            'server_metadata' => 'bl-backpack.oauth.metadata.server',
            'register' => 'bl-backpack.oauth.register',
            'authorize' => 'bl-backpack.oauth.authorize',
            'token' => 'bl-backpack.oauth.token',
            'userinfo' => 'bl-backpack.oauth.userinfo',
            'mcp' => 'bl-backpack.mcp',
        ];
        $endpoints = [];
        foreach ($names as $key => $routeName) {
            $route = RouteFacade::getRoutes()->getByName($routeName);
            if (!$route) {
                continue;
            }
            $endpoints[$key] = [
                'name' => $key,
                'route' => $routeName,
                'method' => $key === 'mcp' ? 'POST' : array_values(array_diff($route->methods(), ['HEAD']))[0],
                'uri' => $route->uri(),
            ];
        }

        return [
            'scopes' => config('bl-backpack.api.oauth.scopes', []),
            'registration' => isset($endpoints['register']),
            'endpoints' => $endpoints,
        ];
    }

    private function endpoint(Route $route, string $name, ?string $basename): array
    {
        $parameters = [];
        $path = array_map(function ($segment) use (&$parameters) {
            if (preg_match('/^\{(\w+)\??\}$/', $segment, $m)) {
                $parameters[] = $m[1];
                return '{' . $m[1] . '}';
            }
            return $segment;
        }, explode('/', $route->uri()));
        return [
            'name' => $name,
            'route' => $route->getName(),
            'basename' => $basename,
            'operation' => $route->getAction('api_operation') ?? $route->getAction('operation'),
            'method' => array_values(array_diff($route->methods(), ['HEAD', 'PUT']) ?: ['PUT'])[0],
            'uri' => implode('/', $path),
            'parameters' => $parameters,
            'mcp' => McpController::publishesTool($route),
            'docs' => $this->docsUrl($route, $basename ?? 'auth', $route->getAction('api_operation') ?? $route->getAction('operation'), $name),
            'documentation' => $route->getAction('api_documentation')
                ?: $this->controllerDocumentation($route, $route->getAction('api_operation') ?? $route->getAction('operation')),
        ];
    }

    private function controllerDocumentation(Route $route, ?string $operation = null): ?string
    {
        $controller = $this->controller($route);
        if (!$controller || !method_exists($controller, 'apiDocumentation')) {
            return null;
        }

        $documentation = $this->call($controller, 'apiDocumentation', [$operation]);
        return is_string($documentation) && trim($documentation) !== '' ? $documentation : null;
    }

    /**
     * The documentation url of an endpoint (or, without operation and name, of the whole resource).
     * Lookup keys, most specific first: the operation, the endpoint name, '*'. Sources: the controller's apiDocs()
     * (array key => url), config bl-backpack.api.docs.links[basename], then the config bl-backpack.api.docs.url template
     * with {basename}, {operation} and {name}.
     */
    private function docsUrl(Route $route, string $basename, ?string $operation, ?string $name): ?string
    {
        $keys = array_values(array_filter([$operation, $name, '*']));
        if ($operation === null && $name === null) {
            $keys = ['*'];
        }
        $sources = [];
        $controller = $this->controller($route);
        if ($controller && method_exists($controller, 'apiDocs')) {
            $sources[] = (array)$this->call($controller, 'apiDocs');
        }
        $sources[] = (array)config("bl-backpack.api.docs.links.$basename", []);
        foreach ($sources as $links) {
            foreach ($keys as $key) {
                if (is_string($links[$key] ?? null) && $links[$key] !== '') {
                    return $links[$key];
                }
            }
        }
        $template = config('bl-backpack.api.docs.url');
        if (!is_string($template) || $template === '') {
            return null;
        }
        $url = strtr($template, ['{basename}' => $basename, '{operation}' => $operation ?? '', '{name}' => $name ?? '']);
        return $operation === null && $name === null ? rtrim($url, '#/') : $url;
    }

    private function controller(Route $route): ?object
    {
        $class = $route->getControllerClass();
        if (!$class || !method_exists($class, 'jsonApiGate')) {
            return null;
        }
        $basename = explode('.', Str::after((string)$route->getName(), self::PREFIX))[0];
        return $this->controllers[$class] ??= $this->newController($class, $basename);
    }

    /** A controller without its constructor, which is what normally sets the basename the default resource type comes from */
    private function newController(string $class, string $basename): object
    {
        $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        if (property_exists($controller, 'basename')) {
            $controller->basename = $basename;
        }
        return $this->withDefaults($controller);
    }

    /**
     * Runs the setup{Operation}Defaults() methods, which is where operations register their api attributes. Backpack only
     * runs them during a request, and the controller here is built without its constructor. Defaults that need the crud
     * panel can't run here, so failures are ignored (register the api attributes first in such a method).
     */
    public function withDefaults(object $controller): object
    {
        $this->isolated(function () use ($controller) {
            foreach ((new \ReflectionClass($controller))->getMethods() as $method) {
                if (!preg_match('/^setup\w+Defaults$/', $method->getName()) || $method->getNumberOfRequiredParameters()) {
                    continue;
                }
                try {
                    $method->invoke($controller);
                } catch (\Throwable $e) {
                    // not runnable without a crud panel
                }
            }
        });
        return $controller;
    }

    /**
     * Runs the callback without leaving anything behind in the CrudManager: touching $this->crud on a controller
     * built here would otherwise register an empty crud panel (and could become the "parent" controller of the request).
     */
    private function isolated(\Closure $callback): void
    {
        $manager = app('CrudManager');
        $reflection = new \ReflectionObject($manager);
        $properties = [];
        foreach (['cruds', 'initializedOperations', 'activeControllerStack'] as $name) {
            if ($reflection->hasProperty($name)) {
                $property = $reflection->getProperty($name);
                $properties[$name] = [$property, $property->getValue($manager)];
            }
        }
        try {
            $callback();
        } finally {
            foreach ($properties as [$property, $value]) {
                $property->setValue($manager, $value);
            }
            \Illuminate\Support\Facades\Facade::clearResolvedInstance('crud');
        }
    }

    /** With a route the call runs as a request to it (see withRequest()), for methods which read the current request or route */
    private function call(object $controller, string $method, array $arguments = [], ?Route $route = null): mixed
    {
        $invoke = fn() => (new \ReflectionMethod($controller, $method))->invokeArgs($controller, $arguments);
        return $route ? $this->withRequest($route, $this->getMethod($arguments[0], $route), $invoke) : $invoke();
    }

    /**
     * Whether the api refuses this route. Only a secret without an explicit opt in is refused: an operation with no
     * registered attributes simply exposes only its id, see JsonApiSupport
     */
    private function isBlocked(Route $route): bool
    {
        if (!$controller = $this->controller($route)) {
            return false;
        }
        // revealing a secret needs an explicit opt in, see SecretOperation (the secret attribute is only known at request time,
        // so any opt in counts here)
        return match ($route->getAction('operation')) {
            'secret' => !method_exists($controller, 'jsonApiSensitiveAllowlist')
                || empty($controller::jsonApiSensitiveAllowlist()),
            default => false,
        };
    }

    /** Whether the operation declares a list as its resultset, see JsonApiSupport::registerApiAttributes() */
    private function isList(Route $route, string $operation): bool
    {
        $controller = $this->controller($route);
        if ($controller && method_exists($controller, 'jsonApiOperationIsList')) {
            return (bool)$this->call($controller, 'jsonApiOperationIsList', [$operation]);
        }
        return $operation === 'list';
    }

    /** The JSON:API type exposed by an operation, defaulting to the controller basename */
    private function resourceType(Route $route, string $basename, ?string $operation): string
    {
        $controller = $this->controller($route);
        if (!$controller || !method_exists($controller, 'jsonApiExposedType')) {
            return $basename;
        }
        try {
            $type = (string)$this->call($controller, 'jsonApiExposedType', [$operation]);
            return $type !== '' ? $type : $basename;
        } catch (\Throwable $e) {
            $this->warnings[] = "Resource type of {$route->getControllerClass()} is unknown ({$e->getMessage()})";
            return $basename;
        }
    }

    /** The JSON:API type of the request document of an operation, from registerApiRequest()'s type, defaulting to the controller basename */
    private function requestType(Route $route, string $basename, string $operation): string
    {
        $controller = $this->controller($route);
        if (!$controller || !method_exists($controller, 'jsonApiRequestType')) {
            return $basename;
        }
        $type = (string)$this->call($controller, 'jsonApiRequestType', [$operation]);
        return $type !== '' ? $type : $basename;
    }

    /** @return array<string, array> the attributes the endpoint's operation exposes with a json schema each */
    private function attributes(Route $route, string $basename): array
    {
        $controller = $this->controller($route);
        $operation = $route->getAction('api_operation') ?? $route->getAction('operation');
        $attributes = $controller ? $this->call($controller, 'jsonApiAttributes', [$operation], $route) : [];
        if (!$attributes) {
            return [];
        }
        $types = $controller ? $this->call($controller, 'jsonApiAttributeTypes', [$operation], $route) : [];
        $columns = [];
        try {
            $model = new (ControllerHelper::getControllerConfigByBasename($basename)['model']);
            foreach (Schema::connection($model->getConnectionName())->getColumns($model->getTable()) as $column) {
                $columns[$column['name']] = $column;
            }
        } catch (\Throwable $e) {
            $this->warnings[] = "Attribute types of {$route->getControllerClass()} are unknown ({$e->getMessage()})";
        }
        $result = [];
        foreach ($attributes as $key => $value) {
            if (is_int($key)) {
                $name = $value;
                $schema = isset($columns[$name]) ? $this->columnSchema($columns[$name]) : [];
            } else {
                $name = $key;
                $schema = $value instanceof \Closure ? [] : $this->literalSchema($value);
            }
            // a manually declared type wins, it is how computed or non column attributes are documented
            $result[$name] = $types[$name] ?? $schema;
        }
        return $result;
    }

    /** @return array<string, array{type: string, many: bool, types?: string[]}> the relationships (a polymorphic one lists all its 'types') the endpoint's operation exposes, by relation name */
    private function relationships(Route $route, string $basename, ?string $operation = null): array
    {
        $controller = $this->controller($route);
        $operation ??= $route->getAction('api_operation') ?? $route->getAction('operation');
        $registered = $controller ? $this->call($controller, 'jsonApiRelationships', [$operation], $route) : [];
        $methods = $controller && method_exists($controller, 'jsonApiRelationshipMethods')
            ? $this->call($controller, 'jsonApiRelationshipMethods', [$operation], $route)
            : [];
        if (!$registered) {
            return [];
        }
        $model = null;
        try {
            $model = new (ControllerHelper::getControllerConfigByBasename($basename)['model']);
        } catch (\Throwable $e) {
            $this->warnings[] = "Relationships of {$route->getControllerClass()} are unknown ({$e->getMessage()})";
        }
        $result = [];
        foreach ($registered as $name => $related) {
            $many = false;
            $method = $methods[$name] ?? $name;
            try {
                $many = JsonApiResourceHelper::describeRelation($model, $method)['many'];
            } catch (\Throwable $e) {
                $this->warnings[] = "Cardinality of relationship '$name' of {$route->getControllerClass()} is unknown ({$e->getMessage()})";
            }
            if (is_array($related)) {
                $types = array_values(array_unique(array_map(fn($basename) => $this->relatedResourceType($basename), $related)));
                $result[$name] = ['type' => $types[0], 'types' => $types, 'many' => $many];
                continue;
            }
            $result[$name] = ['type' => $this->relatedResourceType($related), 'many' => $many];
        }
        return $result;
    }

    /** The JSON:API type exposed by the controller behind a related basename */
    private function relatedResourceType(string $basename): string
    {
        try {
            ControllerHelper::getControllerConfigs();
            $config = ControllerHelper::getControllerConfigByBasename($basename);
            $class = $config['controller']['class'] ?? null;
            if (!is_string($class) || $class === '') {
                return $basename;
            }
            $controller = $this->controllers[$class] ??= $this->newController($class, $basename);
            if (!method_exists($controller, 'jsonApiExposedType')) {
                return $basename;
            }
            $type = (string)$this->call($controller, 'jsonApiExposedType', ['show']);
            return $type !== '' ? $type : $basename;
        } catch (\Throwable $e) {
            $this->warnings[] = "Resource type of related '$basename' is unknown ({$e->getMessage()})";
            return $basename;
        }
    }

    private function literalSchema(mixed $value): array
    {
        return match (true) {
            is_bool($value) => ['type' => 'boolean'],
            is_int($value) => ['type' => 'integer'],
            is_float($value) => ['type' => 'number'],
            default => ['type' => 'string'],
        };
    }

    private function columnSchema(array $column): array
    {
        $type = strtolower($column['type_name'] ?? $column['type'] ?? '');
        $schema = match (true) {
            ($column['type'] ?? '') === 'tinyint(1)' || in_array($type, ['bool', 'boolean']) => ['type' => 'boolean'],
            str_contains($type, 'int') => ['type' => 'integer'],
            in_array($type, ['decimal', 'numeric', 'float', 'double', 'real']) => ['type' => 'number'],
            $type == 'date' => ['type' => 'string', 'format' => 'date'],
            in_array($type, ['datetime', 'timestamp']) => ['type' => 'string', 'format' => 'date-time'],
            default => ['type' => 'string'],
        };
        if ($column['nullable'] ?? false) {
            $schema['nullable'] = true;
        }
        return $schema;
    }

    /**
     * The fields a client sends to create/update, from the rules of the controller's form request. The controller has to set it
     * with $this->crud->setValidation(SomeRequest::class) in setup(), and it has to extend CreateUpdateRequest. The
     * setupCreateOperation()/setupUpdateOperation() of the controller are never run.
     *
     * @return array<string, array>|null null if the controller doesn't offer it
     */
    private function operationFields(Route $route, string $operation): ?array
    {
        $class = $route->getControllerClass();
        $key = "$class:$operation";
        if (array_key_exists($key, $this->fieldCache)) {
            return $this->fieldCache[$key];
        }
        return $this->fieldCache[$key] = $this->readFields($route, $class, $operation);
    }

    /**
     * The format of the request body of an operation, the inputFormatType() of its form request when that uses the
     * InputFormatType trait (the registered one, else the one the crud panel sets up), 'json' otherwise. Same rule as JsonApiRequestHelper::mergeInput().
     */
    private function requestFormat(Route $route, string $operation): string
    {
        if (!$route->getControllerClass()) {
            return 'json';
        }
        try {
            $class = $this->registeredRequest($route, $operation)
                ?? $this->formRequestClass($route, $route->getControllerClass());
        } catch (\Throwable $e) {
            return 'json';
        }
        if (!is_string($class)) {
            return 'json';
        }
        return JsonApiRequestHelper::inputFormatOf(new $class);
    }

    /** The form request the operation registered with registerApiRequest(), null if it didn't */
    private function registeredRequest(Route $route, string $operation): ?string
    {
        $controller = $this->controller($route);
        if (!$controller || !method_exists($controller, 'jsonApiRequestClass')) {
            return null;
        }
        return $this->call($controller, 'jsonApiRequestClass', [$operation]);
    }

    private function readFields(Route $route, string $class, string $operation): ?array
    {
        try {
            $registered = $this->registeredRequest($route, $operation);
            $requestClass = $registered ?? $this->formRequestClass($route, $class);
            if (!$requestClass || (!$registered && !is_subclass_of($requestClass, CreateUpdateRequest::class))) {
                $this->warnings[] = "$class doesn't set a CreateUpdateRequest with \$this->crud->setValidation() in setup(), "
                    . "so the $operation body of " . Str::after((string)$route->getName(), self::PREFIX) . " is left empty"
                    . ($requestClass ? " (it sets $requestClass)" : '');
                return null;
            }
            $method = $this->getMethod($operation, $route);
            $rules = $this->withRequest($route, $method, fn() => OperationRequestHelper::rules(new $requestClass(), $operation));
            return RuleSchema::fields($rules, config('tenant.foreign_key'));
        } catch (\Throwable $e) {
            $this->warnings[] = "Could not read the $operation rules of $class ({$e->getMessage()}), its body is left empty";
            return null;
        }
    }

    /**
     * The form request class the controller sets up, without running any setupXxxOperation(): the panel is initialized for
     * an operation name which has no such method, so only setup() and the defaults run
     */
    private function formRequestClass(Route $route, string $class): ?string
    {
        if (array_key_exists($class, $this->formRequests)) {
            return $this->formRequests[$class];
        }
        return $this->formRequests[$class] = $this->withRequest($route, 'GET', function () use ($class) {
            $controller = app($class);
            $crud = CrudManager::getCrudPanel($controller);
            $crud->setOperation(self::NEUTRAL_OPERATION);
            $crud->initialized = false;
            CrudManager::pushActiveController($class);
            try {
                $controller->initializeCrudPanel(request(), $crud);
                $formRequest = $crud->getFormRequest();
                return is_string($formRequest) ? $formRequest : null;
            } finally {
                CrudManager::popActiveController();
            }
        });
    }

    /**
     * Runs the callback as if a request of this method was being dispatched to the route: the controllers and requests ask the
     * request and the current route what is being done (RouteHelper::is_create())
     */
    private function withRequest(Route $route, string $method, \Closure $callback): mixed
    {
        // a registered route has no parameters until it is bound to a request ("Route is not bound"), so bind a copy to a sample one
        $route = clone $route;
        $request = Request::create('/' . preg_replace('/\{\w+\??\}/', '1', ltrim($route->uri(), '/')), $method);
        $request->headers->set('Accept', JsonApiRequestHelper::MEDIA_TYPE);
        $request->headers->set('Content-Type', JsonApiRequestHelper::MEDIA_TYPE);
        $route->bind($request);
        $request->setRouteResolver(fn() => $route);
        $router = app('router');
        $restore = [];
        foreach (['current' => $route, 'currentRequest' => $request] as $property => $value) {
            $reflection = new \ReflectionProperty($router, $property);
            $restore[$property] = [$reflection, $reflection->getValue($router)];
            $reflection->setValue($router, $value);
        }
        $originalRequest = app('request');
        app()->instance('request', $request);
        try {
            return $callback();
        } finally {
            app()->instance('request', $originalRequest);
            foreach ($restore as [$reflection, $value]) {
                $reflection->setValue($router, $value);
            }
        }
    }

    public static function exampleValue(array $schema): mixed
    {
        if (array_key_exists('default', $schema)) {
            return $schema['default'];
        }
        return match ($schema['type'] ?? 'string') {
            'array' => [],
            'boolean' => false,
            'integer', 'number' => 0,
            default => '',
        };
    }

    /**
     * @param string $operation
     * @param Route $route
     * @return mixed|string
     */
    public function getMethod(string $operation, Route $route): mixed
    {
        $method = match ($operation) {
            'create' => 'POST',
            'update' => 'PUT',
            default => array_values(array_diff($route->methods(), ['HEAD']))[0] ?? 'POST',
        };
        return $method;
    }
}
