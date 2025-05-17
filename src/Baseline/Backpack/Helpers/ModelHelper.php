<?php

namespace Baseline\Backpack\Helpers;

use Illuminate\Support\Facades\Log;

class ModelHelper
{
    /*
     * This method is used to delete all child models of a given relation for a parent model.
     */
    public static function cascadeDelete($model, $relationName)
    {
        $result = $model->$relationName;
        if ($result != null) {
            if (is_a($result, \Illuminate\Database\Eloquent\Collection::class)) {
                foreach ($result as $child) {
                    Log::debug("Deleting child model " . get_class($child) . "[id=" . $child->id . "] of parent model " . get_class($model) . "[id=" . $model->id . "]");
                    $child->delete();
                }
            } else {
               Log::debug("Deleting child model " . get_class($result) . "[id=" . $result->id . "] of parent model " . get_class($model) . "[id=" . $model->id . "]");
                $result?->delete();
            }
        }
    }
    
    public static function smap($array, $obj, $include_null = true)
    {
        $results = [];
        foreach ($array as $key) {
            if (!$include_null && $obj->$key === null) {
                continue;
            }
            $results[$key] = $obj->$key;
        }
        return $results;
    }
}