<?php

namespace Baseline\Backpack\Helpers\JsonApi;

use Baseline\Backpack\Resources\ApiAttributesResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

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
     * How a registered relationship method is exposed.
     *
     * - kind 'relation': an Eloquent relation, loaded by the query (with()). Its return type is a Relation, or it is
     *   undeclared and returns one.
     * - kind 'method': a method returning a model (to-one) or a collection (to-many), which isn't a relation. It is
     *   called per entry only when it is included. Its return type must be declared.
     *
     * @return array{kind: string, many: bool, foreign_key: ?string, morph?: array{foreign_key: string, type_column: string}} 'morph' is set for a MorphTo,
     *         which has no single related type (see registerApiRelationships())
     * @throws \LogicException when the method is missing or returns an unsupported type
     */
    public static function describeRelation(Model $model, string $method): array
    {
        if (!method_exists($model, $method)) {
            throw new \LogicException(get_class($model) . " has no relationship method '$method'");
        }
        $returnType = (new \ReflectionMethod($model, $method))->getReturnType();
        if ($returnType !== null && !$returnType instanceof \ReflectionNamedType) {
            throw new \LogicException(get_class($model) . "::$method() must declare a single class or collection return type for the api relationship");
        }
        $declared = $returnType?->getName();

        if ($declared === null || is_a($declared, Relation::class, true)) {
            $relation = $model->$method();
            if ($relation instanceof Relation) {
                if ($relation instanceof MorphTo) {
                    return [
                        'kind' => 'relation',
                        'many' => false,
                        'foreign_key' => null,
                        'morph' => ['foreign_key' => $relation->getForeignKeyName(), 'type_column' => $relation->getMorphType()],
                    ];
                }
                return [
                    'kind' => 'relation',
                    'many' => self::relationIsMany($relation),
                    'foreign_key' => $relation instanceof BelongsTo && $relation->getOwnerKeyName() === $relation->getRelated()->getKeyName()
                        ? $relation->getForeignKeyName() : null,
                ];
            }
            if ($declared === null) {
                throw new \LogicException(get_class($model) . "::$method() is not an Eloquent relation, declare its return type (a Model, or a Collection) to expose it in the api");
            }
        }

        if ($declared === 'iterable' || $declared === 'array' || is_a($declared, Collection::class, true)) {
            return ['kind' => 'method', 'many' => true, 'foreign_key' => null];
        }
        if (is_a($declared, Model::class, true)) {
            return ['kind' => 'method', 'many' => false, 'foreign_key' => null];
        }
        throw new \LogicException(get_class($model) . "::$method() returns $declared, which can't be exposed as an api relationship; return a Model, a Collection or a Relation");
    }

    /** Loads the result of a method which isn't a relation onto the entry, so its resource linkage and includes can use it */
    public static function loadMethodRelation(Model $entry, string $method): void
    {
        if (!$entry->relationLoaded($method)) {
            $entry->setRelation($method, $entry->$method());
        }
    }

    /**
     * The key of a polymorphic map ('morph alias or class' => ...) a related model belongs to, null when it isn't mapped.
     *
     * @param string[] $candidates the stored morph type, or the morph class and class name of the model
     */
    public static function morphMapKey(array $candidates, array $map): ?string
    {
        foreach ($candidates as $candidate) {
            if (!is_string($candidate) || $candidate === '') {
                continue;
            }
            if (isset($map[$candidate])) {
                return $candidate;
            }
            $class = Relation::getMorphedModel($candidate);
            if ($class !== null && isset($map[$class])) {
                return $class;
            }
            $alias = array_search($candidate, Relation::morphMap(), true);
            if (is_string($alias) && isset($map[$alias])) {
                return $alias;
            }
        }
        return null;
    }

    /** The key of a polymorphic map the model belongs to, null when it isn't mapped */
    public static function morphMapKeyOf(Model $model, array $map): ?string
    {
        return self::morphMapKey([$model->getMorphClass(), get_class($model)], $map);
    }

    /**
     * The relationships member: resource linkage of a relation which is loaded, or of a plain belongs to relation from its
     * foreign key (no query). Any other relation is left out until it is included, to not query per entry.
     * A polymorphic relation (descriptor 'morph') gets the type of each related model from the descriptor's 'types' (morph key => type),
     * a related model which isn't in it is left out.
     *
     * @param array<string, array{type: ?string, many: bool, foreign_key: ?string, method?: string, morph?: array, types?: array<string, string>}> $descriptors by exposed relation name
     */
    private static function relationships(Model $entry, array $descriptors): array
    {
        $result = [];
        foreach ($descriptors as $name => $descriptor) {
            $method = $descriptor['method'] ?? $name;
            $types = $descriptor['types'] ?? null;
            $identify = function ($model) use ($descriptor, $types) {
                $type = $types === null
                    ? $descriptor['type']
                    : ($types[self::morphMapKeyOf($model, $types) ?? ''] ?? null);
                return $type === null ? null : ['type' => $type, 'id' => (string)$model->getKey()];
            };
            if ($entry->relationLoaded($method)) {
                $related = $entry->getRelation($method);
                $result[$name] = ['data' => $descriptor['many']
                    ? collect($related)->map($identify)->filter()->values()->all()
                    : ($related ? $identify($related) : null)];
            } elseif (isset($descriptor['morph'])) {
                $id = $entry->getAttribute($descriptor['morph']['foreign_key']);
                $stored = $entry->getAttribute($descriptor['morph']['type_column']);
                $key = self::morphMapKey([$stored], $types ?? []);
                $result[$name] = ['data' => $id === null || $key === null ? null : ['type' => $types[$key], 'id' => (string)$id]];
            } elseif ($descriptor['foreign_key'] !== null) {
                $id = $entry->getAttribute($descriptor['foreign_key']);
                $result[$name] = ['data' => $id === null ? null : ['type' => $descriptor['type'], 'id' => (string)$id]];
            }
        }
        return $result;
    }
}
