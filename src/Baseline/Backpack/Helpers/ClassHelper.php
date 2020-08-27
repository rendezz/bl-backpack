<?php
/**
 * Created by PhpStorm.
 * User: darren
 * Date: 09/05/2020
 * Time: 19:50
 */

namespace Baseline\Backpack\Helpers;


class ClassHelper
{
    public static function accessProtected($obj, $prop) {
        $reflection = new \ReflectionClass($obj);
        $property = $reflection->getProperty($prop);
        $property->setAccessible(true);
        return $property->getValue($obj);
    }
}
