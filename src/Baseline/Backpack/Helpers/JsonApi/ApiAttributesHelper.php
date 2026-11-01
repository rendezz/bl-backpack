<?php

namespace Baseline\Backpack\Helpers\JsonApi;

use Illuminate\Database\Eloquent\Model;

/**
 * Helpers for a controller's registered api attributes, an allowlist of everything the api returns (none registered
 * means only the id is returned). It uses the same format as the fetch_attributes of the FetchOperation:
 *  - 'name'                  a model attribute
 *  - 'label' => fn($entry)   a computed value (must be a Closure)
 *  - 'label' => 'literal'    a fixed value
 */
class ApiAttributesHelper
{
    public const SENSITIVE_PATTERN = '/(password|passwd|secret|token|api_?key|private_?key|remember)/i';

    public static function isSensitiveName(string $name): bool
    {
        return (bool)preg_match(self::SENSITIVE_PATTERN, $name);
    }

    /** @return string[] the names which look sensitive */
    public static function sensitive(array $names): array
    {
        return array_values(array_filter($names, fn($name) => self::isSensitiveName((string)$name)));
    }

    /** @return string[] the names which don't look sensitive */
    public static function exposable(array $names): array
    {
        return array_values(array_filter($names, fn($name) => !self::isSensitiveName((string)$name)));
    }

    /** @return string[] the name of every attribute in the output */
    public static function names(array $attributes): array
    {
        $names = [];
        foreach ($attributes as $key => $value) {
            $names[] = is_int($key) ? $value : $key;
        }
        return $names;
    }

    /**
     * @return string[] the attributes which can be filtered/sorted on: the plain names, and the computed ones whose name
     * is a column (the caller intersects them with the table columns, so other computed values are never queryable)
     */
    public static function columns(array $attributes): array
    {
        $columns = [];
        foreach ($attributes as $key => $value) {
            if (is_int($key)) {
                $columns[] = $value;
            } elseif ($value instanceof \Closure) {
                $columns[] = $key;
            }
        }
        return array_values(array_unique($columns));
    }

    /**
     * The exposed attributes which are hidden on the model or look sensitive and haven't been explicitly allowed
     * @return string[]
     */
    public static function unsafe(array $attributes, Model $model, array $allowed = []): array
    {
        $hidden = $model->getHidden();
        $ignore = [$model->getKeyName(), config('tenant.foreign_key')];
        return array_values(array_filter(self::names($attributes), fn($name) => !in_array($name, $allowed, true)
            && !in_array($name, $ignore, true)
            && (in_array($name, $hidden, true) || self::isSensitiveName((string)$name))));
    }

    /** @param Model|array $entry a model, or an associative array whose keys play the part of the attributes */
    public static function build(Model|array $entry, array $attributes): array
    {
        $result = [];
        foreach ($attributes as $key => $value) {
            if (is_int($key)) {
                $result[$value] = is_array($entry) ? ($entry[$value] ?? null) : $entry->getAttribute($value);
            } else {
                $result[$key] = $value instanceof \Closure ? $value($entry) : $value;
            }
        }
        return $result;
    }
}
