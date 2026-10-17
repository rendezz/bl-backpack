<?php

namespace Baseline\Backpack\JsonApi;

use Illuminate\Database\Eloquent\Model;

class JsonApiResource
{
    /**
     * @param Model $entry
     * @param string $type the controller basename
     * @param object|null $transformer optional object with transform($entry): array
     * @param array|null $allowed the controller's apiAttributes(), used when there is no transformer
     */
    public static function make(Model $entry, string $type, ?object $transformer = null, ?string $selfBase = null, ?array $allowed = null): array
    {
        if ($transformer && method_exists($transformer, 'transform')) {
            $attributes = $transformer->transform($entry);
        } elseif ($allowed !== null) {
            $attributes = ApiAttributes::build($entry, $allowed);
        } else {
            // there is deliberately no "everything on the model" fallback, that would leak whatever gets added to a table later
            throw new \LogicException('No api attributes or transformer declared for ' . $type);
        }
        unset($attributes[$entry->getKeyName()], $attributes[config('tenant.foreign_key')]);
        $resource = [
            'type' => $type,
            'id' => (string)$entry->getKey(),
            'attributes' => (object)$attributes,
        ];
        if ($selfBase) {
            $resource['links'] = ['self' => rtrim($selfBase, '/') . '/' . $entry->getKey()];
        }
        return $resource;
    }
}
