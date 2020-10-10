<?php
/**
 * Created by PhpStorm.
 * User: darren
 * Date: 14/04/2018
 * Time: 16:30
 */

namespace Baseline\Backpack\Helpers;


use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;

class ValidationHelper
{

    public static function addValidator($name)
    {
        if (method_exists(__CLASS__, $name)) {
            Validator::extend($name, '\Baseline\Backpack\Helpers\ValidationHelper::' . $name, trans('bl-backpack.validator_' . $name));
        } else {
            throw new \Exception("There is no validation $name");
        }
    }

    public static function in_tenant($attribute, $value, $parameters) {
        // If the value is blank, don't check it.
        if(!$value) return true;
        // $paramaters[0] is the model
        return TenantHelper::checkCurrentTenantOwns($value,$parameters[0]);
    }

    public static function valid_basename($attribute, $value, $parameters)
    {
        return preg_match('/^[a-z0-9-]+$/', $value);
    }

    public static function valid_long($attribute, $value, $parameters)
    {
        return is_numeric($value) && ($value >= -180 && $value <= 180);
    }

    public static function valid_lat($attribute, $value, $parameters)
    {
        return is_numeric($value) && ($value >= -90 && $value <= 90);
    }

    public static function replacer_value_if($message, $attribute, $rule, $parameters)
    {
        return str_replace([':value_if', ':other_field', ':other_value'], $parameters, $message);
    }

    public static function value_if($attribute, $value, $parameters)
    {

        $must_value = $parameters[0];
        $other_field = $parameters[1];
        $other_value = $parameters[2];
        if (request()->input($other_field) == $other_value) {
            return $value == $must_value;
        }
        // return validation passed if the other value isn't what we need it to be
        return true;
    }
}
