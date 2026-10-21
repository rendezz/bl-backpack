<?php

namespace Baseline\Backpack\JsonApi;

use Illuminate\Database\Eloquent\Model;

class JsonApiResource
{
    /**
     * @param Model|array $entry a model, or an associative array (its 'id' key is the id)
     * @param string $type the controller basename
     * @param object|null $transformer optional object with transform($entry): array
     * @param array $allowed the attributes registered for the operation, used when there is no transformer
     * @param int|string $counter the id for an array without an 'id' key
     */
    public static function make(Model|array $entry, string $type, ?object $transformer = null, ?string $selfBase = null, array $allowed = [], int|string $counter = 1): array
    {
        $keyName = $entry instanceof Model ? $entry->getKeyName() : 'id';
        $id = $entry instanceof Model ? $entry->getKey() : ($entry['id'] ?? $counter);
        if ($transformer && method_exists($transformer, 'transform')) {
            $attributes = $transformer->transform($entry);
        } else {
            $attributes = ApiAttributes::build($entry, $allowed);
        }
        unset($attributes[$keyName], $attributes[config('tenant.foreign_key')]);
        $resource = [
            'type' => $type,
            'id' => (string)$id,
            'attributes' => (object)$attributes,
        ];
        if ($selfBase) {
            $resource['links'] = ['self' => rtrim($selfBase, '/') . '/' . $id];
        }
        return $resource;
    }
}
