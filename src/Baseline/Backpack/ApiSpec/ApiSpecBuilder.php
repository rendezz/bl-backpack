<?php

namespace Baseline\Backpack\ApiSpec;

use Backpack\CRUD\CrudManager;
use Baseline\Backpack\Helpers\ControllerHelper;
use Baseline\Backpack\JsonApi\JsonApiRequest;
use Baseline\Backpack\Requests\CreateUpdateRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Inspects the bl-backpack.api.* routes and their controllers and returns a neutral description of the api,
 * which the OpenApiRenderer and PostmanRenderer turn into documents.
 *
 * Result:
 *  - auth:      endpoints of the token routes (login, logout, refresh)
 *  - resources: by basename: endpoints, attributes (name => json schema), create/update (name => field, null if unknown)
 *  - blocked:   names of the routes the api refuses (no apiAttributes() declared, or a secret without opt in)
 *  - warnings:  what could not be inspected
 *
 * An endpoint is: name, route, method, uri, parameters (route parameters), operation, basename, docs (url or null),
 * documentation (markdown or null)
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
    /** an operation name without a setupXxxOperation(), see formRequestClass() */
    private const NEUTRAL_OPERATION = 'api_spec';

    /** @var object[] controller instances (without their constructor) by class, used to inspect the api declarations */
    private array $controllers = [];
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
        $spec = ['auth' => [], 'auth_documentation' => null, 'resources' => [], 'blocked' => [], 'warnings' => []];
        foreach ($routes as $route) {
            if ($this->isBlocked($route)) {
                $spec['blocked'][] = $route->getName();
                continue;
            }
            $suffix = Str::after($route->getName(), self::PREFIX);
            if (in_array($suffix, ['login', 'logout', 'refresh'])) {
                $spec['auth_documentation'] ??= $route->getAction('api_collection_documentation')
                    ?: $this->controllerDocumentation($route);
                $spec['auth'][] = $this->endpoint($route, $suffix, null);
                continue;
            }
            [$basename, $name] = array_pad(explode('.', $suffix, 2), 2, $suffix);
            $resource = &$spec['resources'][$basename];
            $resource ??= [
                'endpoints' => [],
                'attributes' => [],
                'create' => null,
                'update' => null,
                'docs' => $this->docsUrl($route, $basename, null, null),
                'documentation' => $route->getAction('api_collection_documentation')
                    ?: $this->controllerDocumentation($route),
            ];
            $endpoint = $this->endpoint($route, $name, $basename);
            $resource['endpoints'][] = $endpoint;
            if ($endpoint['operation'] == 'create' && $resource['create'] === null) {
                $resource['create'] = $this->operationFields($route, 'create');
            }
            if ($endpoint['operation'] == 'update' && $resource['update'] === null) {
                $resource['update'] = $this->operationFields($route, 'update');
            }
            if (!$resource['attributes']) {
                $resource['attributes'] = $this->attributes($route, $basename);
            }
            unset($resource);
        }
        ksort($spec['resources']);
        $spec['warnings'] = array_values(array_unique($this->warnings));
        return $spec;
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
        return $this->controllers[$class] ??= (new \ReflectionClass($class))->newInstanceWithoutConstructor();
    }

    private function call(object $controller, string $method, array $arguments = []): mixed
    {
        return (new \ReflectionMethod($controller, $method))->invokeArgs($controller, $arguments);
    }

    /**
     * Whether the api refuses this route: the controller hasn't declared its api attributes (or a transformer), see JsonApiSupport
     */
    private function isBlocked(Route $route): bool
    {
        // auth routes and controllers which aren't gated
        if (!$controller = $this->controller($route)) {
            return false;
        }
        $declared = $this->call($controller, 'jsonApiAttributes') !== null || $this->call($controller, 'jsonApiTransformer');
        return match ($route->getAction('operation')) {
            'list', 'show', 'create', 'update', 'delete' => !$declared,
            // revealing a secret needs an explicit opt in, see SecretOperation (the secret attribute is only known at request time,
            // so any opt in counts here)
            'secret' => !property_exists($controller, 'json_api_allow_sensitive')
                || empty((new \ReflectionProperty($controller, 'json_api_allow_sensitive'))->getValue($controller)),
            default => false,
        };
    }

    /** @return array<string, array> the exposed attributes with a json schema each */
    private function attributes(Route $route, string $basename): array
    {
        $controller = $this->controller($route);
        $attributes = $controller ? $this->call($controller, 'jsonApiAttributes') : null;
        if (!$attributes) {
            return [];
        }
        $columns = [];
        try {
            $model = new (ControllerHelper::getControllerConfigByBasename($basename)['model']);
            foreach (Schema::getColumns($model->getTable()) as $column) {
                $columns[$column['name']] = $column;
            }
        } catch (\Throwable $e) {
            $this->warnings[] = "Attribute types of {$route->getControllerClass()} are unknown ({$e->getMessage()})";
        }
        $result = [];
        foreach ($attributes as $key => $value) {
            if (is_int($key)) {
                $result[$value] = isset($columns[$value]) ? $this->columnSchema($columns[$value]) : [];
            } else {
                $result[$key] = $value instanceof \Closure ? [] : $this->literalSchema($value);
            }
        }
        return $result;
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

    private function readFields(Route $route, string $class, string $operation): ?array
    {
        try {
            $requestClass = $this->formRequestClass($route, $class);
            if (!$requestClass || !is_subclass_of($requestClass, CreateUpdateRequest::class)) {
                $this->warnings[] = "$class doesn't set a CreateUpdateRequest with \$this->crud->setValidation() in setup(), "
                    . "so the $operation body of " . Str::after((string)$route->getName(), self::PREFIX) . " is left empty"
                    . ($requestClass ? " (it sets $requestClass)" : '');
                return null;
            }
            $rules = $this->withRequest($route, $operation == 'create' ? 'POST' : 'PUT', function () use ($requestClass, $operation) {
                $request = new $requestClass();
                return $operation == 'create' ? $request->getCreateRules() : $request->getUpdateRules();
            });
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
        $request->headers->set('Accept', JsonApiRequest::MEDIA_TYPE);
        $request->headers->set('Content-Type', JsonApiRequest::MEDIA_TYPE);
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
}
