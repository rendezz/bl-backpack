<?php
/**
 * Created by PhpStorm.
 * User: darren
 * Date: 05/10/2019
 * Time: 13:33
 */

namespace Baseline\Backpack\Helpers;


use Illuminate\Support\Facades\Route;

class RouteHelper
{

    static function is_create($field = null)
    {
        return ControllerHelper::getCurrentController()->crud->getOperation() === 'create';
    }

    static function is_update($field = null)
    {
        return ControllerHelper::getCurrentController()->crud->getOperation() === 'update';
    }

    static function getRouteFromOperation($base_route, $operation)
    {
        $result = $base_route;
        switch ($operation) {
            case 'create':
                $result = $base_route . '/create';
                break;
            case 'update':
                $result = $base_route . '/update';
                break;
        }
        return $result;
    }

    static function getParsedControllerRoute($basename, $additional_components = null)
    {
        return self::parseRoute(ControllerHelper::getControllerConfigByBasename($basename)['full_route'] . ($additional_components ? "/" . $additional_components : ""));
    }

    static function parseRoute($route, $givenParameters = [])
    {
        $parameters = Route::current()->parameters();
        foreach ($givenParameters as $parameter => $value) {
            $route = str_replace('{' . $parameter . '}', $value, $route);
        }
        foreach ($parameters as $parameter => $value) {
            $route = str_replace('{' . $parameter . '}', $value, $route);
        }
        return $route;
    }

    static function getParentObject($basename = null)
    {
        if ($basename == null) {
//            $paramNames = collect(Route::current()->parameterNames());
//            foreach ($paramNames->reverse() as $param) {
//                if ($param != ControllerHelper::getCurrentController()->basename) {
//                    $basename = $param;
//                    break;
//                }
//            }
            $basename = collect(Route::current()->parameterNames())->filter(fn($param) => $param != ControllerHelper::getCurrentController()->basename)->last();
        }
        $id = self::getParentId($basename);
        $config = ControllerHelper::getControllerConfigByBasename($basename);
        if ($id && $config) {
            $model = $config['model'];
            return $model::find($id);
        } else {
            throw new \Exception('Failed to find parent of type ' . $basename);
        }
    }

    static function getParentId($basename = null)
    {
        if ($basename == null) {
            $basename = collect(Route::current()->parameterNames())->filter(fn($param) => $param != ControllerHelper::getCurrentController()->basename)->last();
        }
        if (in_array($basename, Route::current()->parameterNames())) {
            $parent = Route::current()->parameter($basename);
            return $parent;
        } else {
            throw new \Exception('Failed to find parent of type ' . $basename);
        }
    }

}
