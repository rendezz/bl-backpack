<?php


namespace Baseline\Backpack\Transformers;


class BaseTransformer extends \League\Fractal\TransformerAbstract
{

    public function smap($array,$obj) {
        $results = [];
        foreach($array as $key) {
            $results[$key] = $obj->$key;
        }
        return $results;
    }
}
