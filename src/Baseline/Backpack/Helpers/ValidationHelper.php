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

    /**
     * Register a custom validation rule defined by this helper.
     *
     * @param string $name The validation rule name and corresponding method name.
     * @param string $message Fallback validation message when no translation exists.
     * @return void
     * @throws \Exception If no matching method exists.
     */
    public static function addValidator($name, $message = "")
    {
        if (method_exists(__CLASS__, $name)) {
            $trans_key = 'bl-backpack.validator_' . $name;
            $translation = trans($trans_key);
            if (($translation == $trans_key) && $message) {
                $translation = $message;
            }
            Validator::extend($name, '\Baseline\Backpack\Helpers\ValidationHelper::' . $name, $message);
        } else {
            throw new \Exception("There is no validation $name");
        }
    }

    /**
     * Validate that a referenced model belongs to the current tenant.
     *
     * Blank values are accepted so optional fields can use this rule.
     *
     * @param string $attribute The validated input name.
     * @param mixed $value The model identifier to check.
     * @param array<int, mixed> $parameters Rule parameters; the first is the model class.
     * @return bool Whether the value is blank or belongs to the current tenant.
     */
    public static function in_tenant($attribute, $value, $parameters)
    {
        // If the value is blank, don't check it.
        if (!$value) return true;
        // $paramaters[0] is the model
        return TenantHelper::checkCurrentTenantOwns($value, $parameters[0]);
    }

    /**
     * The id of a parent: the route parameter on nested routes, the `<parent>_id` input on the flat api routes.
     */
    private static function routeParentId(string $parent_name)
    {
        return Route::current()?->parameter($parent_name) ?: request()->input($parent_name . '_id');
    }

    /**
     * Validate that a value exists in a collection belonging to the route's parent.
     *
     * Parameters are the parent basename, child collection relationship, and child attribute.
     *
     * @param string $attribute The validated input name.
     * @param mixed $value The value to find in the parent's child collection.
     * @param array<int, mixed> $parameters Rule parameters in the documented order.
     * @return bool Whether a matching child exists.
     * @throws \Exception If required parameters are missing or the parent cannot be resolved.
     */
    public static function in_parent($attribute, $value, $parameters)
    {
        // in_parent:parent,attribute_collection,field_to_check
        if (count($parameters) < 3) {
            throw new \Exception('In parent must have at least 3 parameters : in_parent:parent,attribute_collection,field_to_check');
        }
        $parent_name = $parameters[0];
        $parent_child_collection_attribute = $parameters[1];
        $parent_child_attribute = $parameters[2];
        $config = ControllerHelper::getControllerConfigByBasename($parent_name);
        $parent_id = self::routeParentId($parent_name);
        if ($parent_id && $config) {
            $model = $config['model'];
            $parent = $model::findOrFail($parent_id);
            $query = $parent->$parent_child_collection_attribute()->where($parent_child_attribute, $value);
            return $query->first() != null;
        } else {
            throw new \Exception('Failed to find parent of type ' . $parent_name);
        }
    }

    /**
     * Validate that a value is unique within the current tenant.
     *
     * Parameters are the model class and an optional identifier to exclude from the check.
     *
     * @param string $attribute The database column to check.
     * @param mixed $value The value that must be unique.
     * @param array<int, mixed> $parameters Rule parameters in the documented order.
     * @return bool Whether no other row in the current tenant has the value.
     * @throws \Exception If the model class parameter is missing.
     */
    public static function unique_in_tenant($attribute, $value, $parameters)
    {
        // unique_in_tenant:<class>,[<ignore_id>]
        if (count($parameters) < 1) {
            throw new \Exception('Unique in tenant must have at least 1 parameters : unique_in_tenant:<class>,[ignore_id]');
        }
        $model = $parameters[0];
        $ignore_id = $parameters[1] ?? null;
        $tenant_id = TenantHelper::currentTenantId();
        $query = $model::where($attribute, $value)->where(config('tenant.foreign_key'), $tenant_id);
        if ($ignore_id) {
            $query->where('id', '!=', $ignore_id);
        }
        return $query->first() == null;
    }

    /**
     * Validate that a value is unique in a collection belonging to the route's parent.
     *
     * Parameters are the parent basename, parent collection relationship, and optional identifier to exclude.
     *
     * @param string $attribute The database column to check.
     * @param mixed $value The value that must be unique.
     * @param array<int, mixed> $parameters Rule parameters in the documented order.
     * @return bool Whether no matching child exists under the parent.
     * @throws \Exception If required parameters are missing or the parent cannot be resolved.
     */
    public static function unique_in_parent($attribute, $value, $parameters)
    {
        // unique_in_parent:<parent>,<parent_collection_attribute>,<ignore_id>
        if (count($parameters) < 2) {
            throw new \Exception('Unique in parent must have at least 2 parameters : unique_in_parent:<parent>,<parent_collection_attribute>,<ignore_id>');
        }
        $parent_name = $parameters[0];
        $parent_collection_attribute = $parameters[1];
        $ignore_id = $parameters[2] ?? null;
        $config = ControllerHelper::getControllerConfigByBasename($parent_name);
        $parent_id = self::routeParentId($parent_name);
        if ($parent_id && $config) {
            $model = $config['model'];
            $parent = $model::findOrFail($parent_id);
            $query = $parent->$parent_collection_attribute()->where($attribute, $value);
            if ($ignore_id) {
                $query->where('id', '!=', $ignore_id);
            }
            return $query->first() == null;
        } else {
            throw new \Exception('Failed to find parent of type ' . $parent_name);
        }
    }

    /**
     * Validate a lowercase basename beginning and ending with a letter.
     *
     * The optional first rule parameter replaces the default allowed dash character.
     *
     * @param string $attribute The validated input name.
     * @param mixed $value The value to validate.
     * @param array<int, string> $parameters Optional rule parameters.
     * @return int|false The result from preg_match.
     */
    public static function valid_basename($attribute, $value, $parameters)
    {
        $dash = '-';
        if ($parameters) {
            $dash = $parameters[0];
        }
        return preg_match('/^[a-z][a-z0-9' . $dash . ']+[a-z]$/', $value);
    }

    /**
     * Validate that a value is a longitude in the range -180 through 180.
     *
     * @param string $attribute The validated input name.
     * @param mixed $value The longitude to validate.
     * @param array<int, mixed> $parameters Unused rule parameters.
     * @return bool Whether the value is numeric and within range.
     */
    public static function valid_long($attribute, $value, $parameters)
    {
        return is_numeric($value) && ($value >= -180 && $value <= 180);
    }

    /**
     * Validate that a value is a latitude in the range -90 through 90.
     *
     * @param string $attribute The validated input name.
     * @param mixed $value The latitude to validate.
     * @param array<int, mixed> $parameters Unused rule parameters.
     * @return bool Whether the value is numeric and within range.
     */
    public static function valid_lat($attribute, $value, $parameters)
    {
        return is_numeric($value) && ($value >= -90 && $value <= 90);
    }

    /**
     * Replace placeholders for the value_if custom validation rule.
     *
     * @param string $message The untranslated or translated validation message.
     * @param string $attribute The validated input name.
     * @param string $rule The validation rule name.
     * @param array<int, mixed> $parameters Replacement values in placeholder order.
     * @return string The message with its placeholders replaced.
     */
    public static function replacer_value_if($message, $attribute, $rule, $parameters)
    {
        return str_replace([':value_if', ':other_field', ':other_value'], $parameters, $message);
    }

    /**
     * Validate that a value matches a required value when another input matches its condition.
     *
     * Parameters are the required value, the other input name, and the value that activates the check.
     *
     * @param string $attribute The validated input name.
     * @param mixed $value The submitted value.
     * @param array<int, mixed> $parameters Rule parameters in the documented order.
     * @return bool Whether the conditional comparison passes.
     */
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
