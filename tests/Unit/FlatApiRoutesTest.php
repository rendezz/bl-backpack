<?php

namespace Baseline\Backpack\Tests\Unit;

use Baseline\Backpack\Helpers\ControllerHelper;
use Baseline\Backpack\Tests\TestCase;

class FlatApiRoutesTest extends TestCase
{
    public function test_api_routes_are_not_nested_under_parents(): void
    {
        config(['bl-backpack.api.enabled' => true, 'bl-backpack.api.prefix' => 'api']);
        $config = [
            'basename' => 'variant',
            'baseroute' => 'admin',
            'route' => 'product/{product}/variant',
            'full_route' => 'admin/product/{product}/variant',
            'json_api_routes' => true,
        ];
        $property = new \ReflectionProperty(ControllerHelper::class, 'controllerConfigs');
        $property->setValue(null, ['variant' => $config]);

        ControllerHelper::setupApiRoute('get', 'variant', FlatApiRoutesController::class, 'show', '/{variant}', 'show', 'show');

        $route = app('router')->getRoutes()->getByName('bl-backpack.api.variant.show');
        $this->assertNotNull($route);
        $this->assertSame('api/variant/{variant}', $route->uri());
        $this->assertSame(['variant'], $route->parameterNames());
    }

    public function test_related_routes_can_be_excluded_together_or_one_by_one(): void
    {
        $this->assertTrue(ControllerHelper::isApiRouteExcluded(RelatedExcludedController::class, 'related.tags'));
        $this->assertTrue(ControllerHelper::isApiRouteExcluded(RelatedExcludedController::class, 'related.author'));
        $this->assertFalse(ControllerHelper::isApiRouteExcluded(RelatedExcludedController::class, 'show'));
        $this->assertTrue(ControllerHelper::isApiRouteExcluded(RelatedOneExcludedController::class, 'related.tags'));
        $this->assertFalse(ControllerHelper::isApiRouteExcluded(RelatedOneExcludedController::class, 'related.author'));
    }

    public function test_extra_route_actions_are_kept(): void
    {
        config(['bl-backpack.api.enabled' => true, 'bl-backpack.api.prefix' => 'api']);
        $property = new \ReflectionProperty(ControllerHelper::class, 'controllerConfigs');
        $property->setValue(null, ['post' => ['basename' => 'post', 'baseroute' => 'admin', 'route' => 'post', 'full_route' => 'admin/post']]);

        ControllerHelper::setupApiRoute('get', 'post', FlatApiRoutesController::class, 'related.tags', '/{post}/tags', 'show', 'show', [], 'related', null, null, ['api_relation' => 'tags']);

        $route = app('router')->getRoutes()->getByName('bl-backpack.api.post.related.tags');
        $this->assertSame('api/post/{post}/tags', $route->uri());
        $this->assertSame('tags', $route->getAction('api_relation'));
        $this->assertSame('related', $route->getAction('api_operation'));
    }
}

class RelatedExcludedController
{
    public static $crud_config = ['json_api_routes' => true];
    protected $excludeApiRoutes = ['related'];
}

class RelatedOneExcludedController
{
    public static $crud_config = ['json_api_routes' => true];
    protected $excludeApiRoutes = ['related.tags'];
}

class FlatApiRoutesController
{
    public static $crud_config = ['json_api_routes' => true];
}
