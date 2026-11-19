<?php
/**
 * Created by PhpStorm.
 * User: darren
 * Date: 24/04/2020
 * Time: 23:19
 */

namespace Baseline\Backpack\Helpers;


use Baseline\Backpack\Controller\JsonApi\JsonApiSupport;
use Baseline\Backpack\Helpers\ClassFinder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Nwidart\Modules\Facades\Module;

class ControllerHelper
{

    private static $controllerConfigs;
    private static $controllerConfigsByClass;
    private static $menu;

    /** This method builds the rootmap from the admin controllers
     *
     */
    public static function getControllerConfigs()
    {
        if (self::$controllerConfigs != null) {
            return self::$controllerConfigs;
        }
        // we have to build it
        $classfinder = new ClassFinder();
        $classes = $classfinder->getClassesByNamespace(
            array_merge(
                [
                    'App\Http\Controllers\Admin',
                    'App\Http\Controllers\Global'
                ],
                // Integrations
                array_map(fn($a) => 'App\\Integration\\' . $a . '\\Http\\Controllers\\Admin', config('bl-backpack.integration') ?? []),
                // Modules
                array_map(fn($a) => 'Modules\\' . $a->getName() . '\\Http\\Controllers\\Admin', array_values(Module::allEnabled())),
            )
        );
        $configs = [];
        foreach ($classes as $class) {
            if (isset($class::$crud_config) && !Str::endsWith($class, 'TemplateCrudController') && (!(new \ReflectionClass($class))->isAbstract())) {
                $configs[$class::$crud_config['basename']] = array_merge($class::$crud_config,
                    ['controller' => [
                        'class' => $class,
                        'class_name' => preg_replace('/.*\\\\/', '', $class)
                    ]
                    ]);
            }
        }
        $new_route_map = [];
        foreach ($configs as $basename => $crud_config) {
            $routeObj = $crud_config;
            $routeObj['route'] = $basename;
            if (!isset($routeObj['baseroute'])) {
                foreach (config('bl-backpack.integration') ?? [] as $integration) {
                    if (Str::startsWith($crud_config['controller']['class'], '\App\Integration\\' . $integration)) {
                        $routeObj['baseroute'] = config('backpack.base.route_prefix') . '/' . strtolower($integration);
                        continue;
                    }
                }
                $routeObj['baseroute'] ??= config('backpack.base.route_prefix');
            }
            $parent = key_exists('parent', $crud_config) ? $crud_config['parent'] : null;
            if ($parent) {
                while ($parent) {
                    $parent_config = $configs[$parent];
                    $routeObj['route'] = $parent . '/{' . $parent . '}/' . $routeObj['route'];
                    $parent = key_exists('parent', $parent_config) ? $parent_config['parent'] : null;
                }
            }
            $routeObj['full_route'] = $routeObj['baseroute'] . "/" . $routeObj['route'];
            $new_route_map[$basename] = $routeObj;
        }
        self::$controllerConfigs = $new_route_map;
        // Setup the by class lookup
        foreach ($new_route_map as $basename => $config) {
            self::$controllerConfigsByClass[$config['controller']['class']] = $config;
        }
        return self::$controllerConfigs;
    }

    private static $current_controller;

    static function getCurrentController()
    {
        return self::$current_controller;
    }

    static function setCurrentController($controller)
    {
        self::$current_controller = $controller;
    }

    static function loadControllerRoutes($baseroute)
    {
        foreach (self::getControllerConfigs() as $basename => $config) {
            if ($config['baseroute'] == $baseroute) {
                Route::crud($basename, $config['controller']['class']);
            }
        }
    }

    public static function apiEnabled(): bool
    {
        return (bool)config('bl-backpack.api.enabled', false);
    }

    /** The api route names that 'json_api_routes' => 'readonly' does not publish. Every other api route is published. */
    public const JSON_API_WRITE_ROUTES = ['create', 'update', 'destroy'];

    /** The operations, as registered with registerApiAttributes(), that write. 'json_api_routes' => 'readonly' does not publish them */
    public const JSON_API_WRITE_OPERATIONS = ['create', 'update', 'delete'];

    /**
     * Controllers opt in to api routes with 'json_api_routes' => true in $crud_config. The default is false.
     * 'json_api_routes' => 'readonly' opts in too, but does not publish the JSON_API_WRITE_ROUTES.
     */
    public static function hasJsonApiRoutes($controller): bool
    {
        $class = ltrim(explode('@', (string)$controller)[0], '\\');
        if (!class_exists($class) || !isset($class::$crud_config)) {
            return false;
        }
        return (bool)($class::$crud_config['json_api_routes'] ?? false);
    }

    /** True when 'json_api_routes' => 'readonly' limits the api routes of the controller to reads. */
    public static function isJsonApiReadonly($controller): bool
    {
        $class = ltrim(explode('@', (string)$controller)[0], '\\');
        if (!class_exists($class) || !isset($class::$crud_config)) {
            return false;
        }
        return ($class::$crud_config['json_api_routes'] ?? null) === 'readonly';
    }

    /**
     * Controllers publish their api routes as MCP tools with 'mcp_tools' => true in $crud_config. The default is false.
     * MCP tools are only ever a subset of the published api routes, see McpController.
     */
    public static function hasMcpTools($controller): bool
    {
        $class = ltrim(explode('@', (string)$controller)[0], '\\');
        if (!class_exists($class) || !isset($class::$crud_config)) {
            return false;
        }
        return (bool)($class::$crud_config['mcp_tools'] ?? false);
    }

    /** True when 'mcp_tools' => 'readonly' limits the MCP tools of the controller to reads. */
    public static function isMcpToolsReadonly($controller): bool
    {
        $class = ltrim(explode('@', (string)$controller)[0], '\\');
        if (!class_exists($class) || !isset($class::$crud_config)) {
            return false;
        }
        return ($class::$crud_config['mcp_tools'] ?? null) === 'readonly';
    }

    /**
     * Controllers can opt out of api routes by declaring a property listing the route names to skip, e.g.
     * protected $excludeApiRoutes = ['destroy', 'search'];
     * Names are the route name suffixes: index, search, show, create, update, destroy, secret, related (all related resource routes)
     * or related.{relation} (one of them).
     * Use ['*'] to exclude every api route of the controller.
     */
    public static function isApiRouteExcluded($controller, string $name): bool
    {
        $class = ltrim(explode('@', (string)$controller)[0], '\\');
        if (!class_exists($class)) {
            return false;
        }
        $excluded = (new \ReflectionClass($class))->getDefaultProperties()['excludeApiRoutes'] ?? [];
        $excluded = (array)$excluded;
        return in_array('*', $excluded, true) || in_array($name, $excluded, true)
            || (str_starts_with($name, 'related.') && in_array('related', $excluded, true));
    }

    /**
     * Registers the api equivalent of a crud route, used by the operations' setup*Routes methods.
     * The route lives under the api prefix (instead of the admin prefix of the group it is declared in) and is never nested
     * under the parents of the controller ('api/{basename}/{id}'), clients filter by and set the parent foreign keys themselves.
     * It always answers JSON:API and uses the same controller method, route parameters and operation.
     *
     * @param string|array $methods http method(s)
     * @param string $name route name suffix, the route is named bl-backpack.api.{basename}.{name}
     * @param string $path path after the controller's route, e.g. '', '/search' or '/{basename}/json_fetch'
     * @param string $uses controller method
     * @param string|null $apiOperation operation name exposed in generated API specs
     * @param string|null $apiDocumentation operation Markdown embedded in generated API specs
     * @param string|null $apiCollectionDocumentation collection Markdown embedded in generated API specs
     * @param array $actions extra route actions, e.g. ['api_relation' => 'tags']
     */
    static function setupApiRoute($methods, $routeName, $controller, $name, $path, $uses, $operation, array $where = [], ?string $apiOperation = null, ?string $apiDocumentation = null, ?string $apiCollectionDocumentation = null, array $actions = [])
    {
        if (!self::apiEnabled() || !self::hasJsonApiRoutes($controller)) {
            return;
        }
        if (self::isApiRouteExcluded($controller, $name)) {
            return;
        }
        if (self::isJsonApiReadonly($controller) && in_array($name, self::JSON_API_WRITE_ROUTES, true)) {
            return;
        }
        $config = self::getControllerConfigByBasename($routeName);
        if ($config['baseroute'] == config('tenant.global_baseroute', 'global') && !config('bl-backpack.api.include_global', false)) {
            return;
        }
        $admin_prefix = preg_quote(trim(config('backpack.base.route_prefix', 'admin'), '/'), '%');
        $base = preg_replace('%^' . $admin_prefix . '(/|$)%', '', $config['baseroute']);
        $middleware = ['api', 'bl_api'];
        if ($config['baseroute'] == config('tenant.global_baseroute', 'global')) {
            $middleware[] = 'global_permission';
        } else {
            $middleware[] = 'tenant';
        }
        $router = app('router');
        // the operation traits run inside the admin group, the api routes must not inherit its prefix or middleware
        $groupStack = new \ReflectionProperty($router, 'groupStack');
        $original = $groupStack->getValue($router);
        $groupStack->setValue($router, []);
        try {
            $router->group([
                'prefix' => trim(config('bl-backpack.api.prefix', 'api') . '/' . $base, '/'),
                'middleware' => $middleware,
            ], function () use ($router, $methods, $routeName, $controller, $name, $path, $uses, $operation, $where, $apiOperation, $apiDocumentation, $apiCollectionDocumentation, $actions, $config) {
                $route = $router->match((array)$methods, trim($routeName . $path, '/'), [
                    'as' => 'bl-backpack.api.' . $routeName . '.' . $name,
                    'uses' => $controller . '@' . $uses,
                    'operation' => $operation,
                    'api_operation' => $apiOperation ?? $operation,
                    'api_documentation' => $apiDocumentation,
                    'api_collection_documentation' => $apiCollectionDocumentation,
                    'api_controller' => $controller,
                    'api_name' => $name,
                ] + $actions);
                foreach ($where as $parameter => $regex) {
                    $route->where($parameter, $regex);
                }
            });
        } finally {
            $groupStack->setValue($router, $original);
        }
    }

    public static function getMenuConfig()
    {
        if (!self::$menu) {
            $menu = collect([
                'orphans' => [],
                'sections' => config('bl-backpack.menu.sections'),
            ])->recursive();
            $menu->get('sections')->each(function ($section) {
                $section->put('menuitems', collect([]));
            });
            $menu->get('orphans')->put('menuitems', collect([]));

            foreach (self::getControllerConfigs() as $basename => $config) {
                if ($model_menu = $config['menu'] ?? null) {
                    if ($model_menu['section'] ?? null) {
                        if ($section = $menu['sections']->where('name', $model_menu['section'])->first()) {
                            $section->get('menuitems')->push($config);
                        }
                    } else {
                        $menu->get('orphans')->get('menuitems')->push($config);
                    }
                }
            }
            // sort them by priority
            $menu->get('sections')->each(function ($section) {
                $section->put('menuitems', $section->get('menuitems')->sortBy('menu.priority'));
            });
            $menu->get('orphans')->put('menuitems', $menu->get('orphans')->get('menuitems')->sortBy('menu.priority'));
            self::$menu = $menu->toArray();
        }
        return self::$menu;
    }

    public static function getControllerConfigByBasename($basename)
    {
        return self::$controllerConfigs[$basename] ?? null;
    }

    public static function getControllerConfig($obj)
    {
        return self::$controllerConfigsByClass['\\' . get_class($obj)];
    }

    public static function getParentIndexLabelFromControllerConfig($config)
    {
        if ($value = MiscHelper::getNestedArrayValuesSafely($config, ['parent_index', 'label'])) {
            return $value;
        } else {
            return implode(" ", array_map('ucfirst', explode(" ", $config['entity_name_strings'][1])));
        }
    }

    /**
     * Adds the required SQL clauses to ensure that the scope is defined according to partner and route parameters
     *
     * @param $controller The controller running the route
     */
    public static function limitSearchAndEntries($controller)
    {
        $wheres = [];
        /* moved to isTenant trait, this is now handled by the global scope on the model
        $partner_where = [];
        // If we are requesting global access and we are the super partner, we don't apply the partner_id limit
        if ($controller->global_access && TenantHelper::amISuperTenant()) {
//            Log::info("Skipping tenant check for this route " . Route::currentRouteName() . ", global access is enabled and tenant is a super tenant");
        } else {
            // in every other circumstance we do (SECURITY!!)
            if ($controller->crud->basename == config('tenant.relation')) {
                // we can't add the standard here, we need to add the key, not the foreign key
                $partner_where['column'] = $controller->crud->model->getTable() . '.id';
                $partner_where['value'] = TenantHelper::currentTenantId();
            } else {
                // skip if the model has the IsTenant trait
                if (in_array('Baseline\Backpack\Model\Traits\IsTenant', class_uses_recursive($controller->crud->model))) {
                    // we need to check if this model is not a tenant model (must be explicitely stated)
                    if (!property_exists($controller->crud->model, 'is_non_tenant') || !$controller->crud->model->is_non_tenant) {
                        $partner_where['column'] = $controller->crud->model->getTable() . '.' . (config('tenant.foreign_key'));
                        $partner_where['value'] = TenantHelper::currentTenantId();
                    }
                } else {
                    Log::warning("The model " . get_class($controller->crud->model) . " does not use the IsTenant trait, so the tenant scope is not being applied to this query. This is a potential security risk.");
                }
            }
        }
        if($partner_where) {
            $wheres[$partner_where['column']] = $partner_where['value'];
        }
        */

        $parameters = Route::current()->parameters();
        // Make sure all parameters are in the where clause
        //Log::debug(print_r($controller->ignore_parents,true));
        foreach ($parameters as $param => $value) {
            // we check if the column exists
            //  && Schema::hasColumn($controller->crud->model->getTable(),($param."_id"))
            if ($controller->basename != $param) {
                //$controller->crud->addClause('where', $param . '_id', $value);
                if ($controller->ignore_parents[$controller->basename][$param] ?? null) {
                    //Log::warning("We are not adding parent $param to security where clause because it is listed as being ignored on $controller->basename");
                } elseif (($controller->map_parents[$controller->basename][$param] ?? null) !== null) {
                    // map a parent to another foreign key
                    $wheres[$controller->map_parents[$controller->basename][$param] . "_id"] = $value;
                } else {
                    //Log::debug("Adding $controller->basename - ".$param." ".(debug_backtrace()[1]['function']));
                    $wheres[$param . '_id'] = $value;
                }
            }
        }
        if ($wheres) {
            $controller->crud->addClause('where', function ($query) use ($wheres) {
                foreach ($wheres as $field => $value) {
                    $query->where($field, $value);
                }
            });
        }
    }

    static function setupBackpackRoute($type, $routeName, $controller, $action, $item_operation = true)
    {
        $config = ControllerHelper::getControllerConfigByBasename($routeName);
        Route::$type($config['route'] . ($item_operation ? '/{' . $routeName . '}' : '') . '/' . $action, [
            'as' => $routeName . '.' . $action,
            'uses' => $controller . '@' . $action,
            'operation' => $action,
        ]);
    }

    public static function hasJsonApiSupport($controller)
    {
        return in_array(JsonApiSupport::class, class_uses_recursive($controller));

    }
}
