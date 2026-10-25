<?php

namespace Baseline\Backpack\Helpers\JsonApi;

use Baseline\Backpack\Resources\ApiAttributesResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;

class JsonApiResourceHelper
{
    /**
     * @param Model|array $entry a model, or an associative array (its 'id' key is the id)
     * @param string $type the controller basename
     * @param object|null $transformer optional object with transform($entry): array
     * @param array|ApiAttributesResource $allowed the attributes registered for the operation, used when there is no transformer;
     *                                              a resource builds the values with its toArray()
     * @param int|string $counter the id for an array without an 'id' key
     */
    public static function make(Model|array $entry, string $type, ?object $transformer = null, ?string $selfBase = null, array|ApiAttributesResource $allowed = [], int|string $counter = 1, array $relationships = []): array
    {
        $keyName = $entry instanceof Model ? $entry->getKeyName() : 'id';
        $id = $entry instanceof Model ? $entry->getKey() : ($entry['id'] ?? $counter);
        if ($transformer && method_exists($transformer, 'transform')) {
            $attributes = $transformer->transform($entry);
        } elseif ($allowed instanceof ApiAttributesResource) {
            $attributes = $allowed::make($entry)->toArray(Request::capture());
        } else {
            $attributes = ApiAttributesHelper::build($entry, $allowed);
        }
        unset($attributes[$keyName], $attributes[config('tenant.foreign_key')]);
        $resource = [
            'type' => $type,
            'id' => (string)$id,
            'attributes' => (object)$attributes,
        ];
        if ($relationships && $entry instanceof Model && $linkage = self::relationships($entry, $relationships)) {
            $resource['relationships'] = $linkage;
        }
        if ($selfBase) {
            $resource['links'] = ['self' => rtrim($selfBase, '/') . '/' . $id];
        }
        return $resource;
    }

    /** Whether the relation returns a collection of related models (to-many) rather than at most one */
    public static function relationIsMany(Relation $relation): bool
    {
        return !($relation instanceof BelongsTo || $relation instanceof HasOne || $relation instanceof MorphOne || $relation instanceof HasOneThrough);
    }

    /**
     * The relationships member: resource linkage of a relation which is loaded, or of a plain belongs to relation from its
     * foreign key (no query). Any other relation is left out until it is included, to not query per entry.
     *
     * @param array<string, array{type: string, many: bool, foreign_key: ?string, method?: string}> $descriptors by exposed relation name
     */
    private static function relationships(Model $entry, array $descriptors): array
    {
        $result = [];
        foreach ($descriptors as $name => $descriptor) {
            $method = $descriptor['method'] ?? $name;
            $type = $descriptor['type'];
            $identify = fn($model) => ['type' => $type, 'id' => (string)$model->getKey()];
            if ($entry->relationLoaded($method)) {
                $related = $entry->getRelation($method);
                $result[$name] = ['data' => $descriptor['many']
                    ? collect($related)->map($identify)->values()->all()
                    : ($related ? $identify($related) : null)];
            } elseif ($descriptor['foreign_key'] !== null) {
                $id = $entry->getAttribute($descriptor['foreign_key']);
                $result[$name] = ['data' => $id === null ? null : ['type' => $type, 'id' => (string)$id]];
            }
        }
        return $result;
    }
}
