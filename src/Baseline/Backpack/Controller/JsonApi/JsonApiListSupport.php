<?php

namespace Baseline\Backpack\Controller\JsonApi;

use Baseline\Backpack\Helpers\JsonApi\ApiAttributesHelper;
use Baseline\Backpack\Responses\JsonApi\JsonApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Schema;

/**
 * Collection querying for controllers which expose the list operation through JSON:API.
 *
 * JsonApiSupport remains the common base so controllers which only use show, create, update,
 * delete, or secret operations do not acquire list-query behavior.
 */
trait JsonApiListSupport
{
    use JsonApiSupport;

    /** Columns which can be filtered/sorted, never more than what is exposed (plus relationship foreign keys for filters) */
    private function jsonApiQueryColumns(string $property): array
    {
        $key = $this->crud->model->getKeyName();
        $declared = $this->jsonApiProperty($property);
        $attributes = $this->jsonApiAttributes();
        $foreignKeys = $property === 'json_api_filterable' ? $this->jsonApiRelationshipForeignKeys() : [];
        if ($attributes === null) {
            return is_array($declared) ? $declared : array_merge([$key], $foreignKeys);
        }
        $exposed = array_merge([$key], ApiAttributesHelper::columns($attributes));
        $columns = Schema::connection($this->crud->model->getConnectionName())->getColumnListing($this->crud->model->getTable());
        $allowed = is_array($declared) ? $declared : array_merge($exposed, $foreignKeys);
        $queryColumns = array_intersect($allowed, array_merge($exposed, $foreignKeys), $columns);
        if ($property === 'json_api_filterable' && is_array($declared)) {
            $queryColumns = array_merge(
                $queryColumns,
                array_filter($declared, fn($path) => is_string($path) && str_contains($path, '.'))
            );
        }
        return array_values(array_unique($queryColumns));
    }

    /** Foreign keys of the belongsTo relationships registered for the current operation, which can be filtered on */
    private function jsonApiRelationshipForeignKeys(): array
    {
        return array_values(array_filter(array_column($this->jsonApiRelationshipDescriptors(), 'foreign_key')));
    }

    /** Resolve an allowlisted field path to its model, optional relationship path and column */
    private function jsonApiFilterTarget(string $path): ?array
    {
        $segments = explode('.', $path);
        $column = array_pop($segments);
        $model = $this->crud->model;
        $relations = [];

        foreach ($segments as $name) {
            if (!method_exists($model, $name) || !is_callable([$model, $name])) {
                return null;
            }
            $relation = $model->$name();
            if (!$relation instanceof Relation) {
                return null;
            }
            $relations[] = $name;
            $model = $relation->getRelated();
        }

        if (!in_array($column, Schema::connection($model->getConnectionName())->getColumnListing($model->getTable()), true)) {
            return null;
        }
        return [
            'relation' => $relations ? implode('.', $relations) : null,
            'table' => $model->getTable(),
            'column' => $column,
        ];
    }

    /** Apply a validated operator; false indicates an invalid operator value */
    private function jsonApiApplyFilter(Builder $query, array $target, string $operator, mixed $value): bool
    {
        $column = $target['table'] . '.' . $target['column'];
        $values = [];
        $isNull = false;
        if ($operator === 'in') {
            if (is_array($value)) {
                if (!array_is_list($value) || array_filter($value, fn($item) => !is_scalar($item))) {
                    return false;
                }
                $values = $value;
            } elseif (is_scalar($value)) {
                $values = explode(',', (string)$value);
            } else {
                return false;
            }
        } elseif ($operator === 'null') {
            if (is_bool($value)) {
                $isNull = $value;
            } elseif (is_string($value) && in_array(strtolower($value), ['true', 'false', '1', '0'], true)) {
                $isNull = in_array(strtolower($value), ['true', '1'], true);
            } else {
                return false;
            }
        } elseif (!is_scalar($value)) {
            return false;
        }

        $apply = function (Builder $builder) use ($column, $operator, $value, $values, $isNull): void {
            switch ($operator) {
                case 'eq':
                    $builder->where($column, '=', $value);
                    break;
                case 'ne':
                    $builder->where($column, '!=', $value);
                    break;
                case 'in':
                    $builder->whereIn($column, $values);
                    break;
                case 'contains':
                    $builder->whereRaw("$column LIKE ? ESCAPE '!'", ['%' . self::escapeLike((string)$value, '!') . '%']);
                    break;
                case 'starts':
                    $builder->whereRaw("$column LIKE ? ESCAPE '!'", [self::escapeLike((string)$value, '!') . '%']);
                    break;
                case 'ends':
                    $builder->whereRaw("$column LIKE ? ESCAPE '!'", ['%' . self::escapeLike((string)$value, '!')]);
                    break;
                case 'gt':
                    $builder->where($column, '>', $value);
                    break;
                case 'gte':
                    $builder->where($column, '>=', $value);
                    break;
                case 'lt':
                    $builder->where($column, '<', $value);
                    break;
                case 'lte':
                    $builder->where($column, '<=', $value);
                    break;
                case 'null':
                    $isNull ? $builder->whereNull($column) : $builder->whereNotNull($column);
                    break;
            }
        };

        if ($target['relation']) {
            $query->whereHas($target['relation'], $apply);
        } else {
            $apply($query);
        }
        return true;
    }

    /**
     * The web list's search over the crud columns, limited to exposed attributes plus columns with their own searchLogic.
     */
    private function jsonApiApplySearch(Builder $query, string $term): void
    {
        $attributes = $this->jsonApiAttributes();
        $exposed = $attributes === null
            ? [$this->crud->model->getKeyName()]
            : array_merge([$this->crud->model->getKeyName()], ApiAttributesHelper::columns($attributes));
        $columns = array_filter($this->crud->columns(), function ($column) use ($exposed) {
            if (!isset($column['type'])) {
                return false;
            }
            $logic = $column['searchLogic'] ?? null;
            if ($logic === false) {
                return false;
            }
            return $logic !== null || in_array($column['name'] ?? null, $exposed, true);
        });
        // Backpack's default search logic wraps the term in % and uses LIKE without an ESCAPE clause, so the
        // default escape character (backslash) is used. Closure searchLogic receives the raw term.
        $likeTerm = self::escapeLike($term, '\\');
        $query->where(function ($q) use ($columns, $term, $likeTerm) {
            foreach ($columns as $column) {
                $raw = ($column['searchLogic'] ?? null) instanceof \Closure;
                $this->crud->applySearchLogicForColumn($q, $column, $raw ? $term : $likeTerm);
            }
        });
    }

    /** Escape LIKE wildcards (% and _) and the escape character itself so they match literally */
    private static function escapeLike(string $value, string $escape): string
    {
        return str_replace([$escape, '%', '_'], [$escape . $escape, $escape . '%', $escape . '_'], $value);
    }

    protected function jsonApiCollectionResponse()
    {
        if ($error = $this->jsonApiGate()) {
            return $error;
        }
        $includes = $this->jsonApiRequestedIncludes();
        $filterable = $this->jsonApiQueryColumns('json_api_filterable');
        $sortable = $this->jsonApiQueryColumns('json_api_sortable');
        $table = $this->crud->model->getTable();
        // Drop the web datatable's default ordering (e.g. orderBy('name') in setup), the client's sort must decide the order
        $query = (clone $this->crud->query)->reorder();

        foreach ((array)request()->input('filter', []) as $column => $value) {
            if ($column === 'search') {
                if (!is_string($value)) {
                    return JsonApiResponse::error(400, 'Invalid Filter', "Invalid value for 'search'", null);
                }
                if ($value !== '') {
                    $this->jsonApiApplySearch($query, $value);
                }
                continue;
            }
            if (!in_array($column, $filterable)) {
                return JsonApiResponse::error(400, 'Invalid Filter', "Cannot filter on '$column'", null);
            }
            $target = $this->jsonApiFilterTarget((string)$column);
            if (!$target) {
                return JsonApiResponse::error(400, 'Invalid Filter', "Cannot filter on '$column'", null);
            }
            if (is_array($value) && !array_is_list($value)) {
                foreach ($value as $operator => $operatorValue) {
                    if (!in_array($operator, ['eq', 'ne', 'in', 'contains', 'starts', 'ends', 'gt', 'gte', 'lt', 'lte', 'null'], true)) {
                        return JsonApiResponse::error(400, 'Invalid Filter', "Unsupported filter operator '$operator'", null);
                    }
                    if (!$this->jsonApiApplyFilter($query, $target, $operator, $operatorValue)) {
                        return JsonApiResponse::error(400, 'Invalid Filter', "Invalid value for '$operator' on '$column'", null);
                    }
                }
            } elseif (!$this->jsonApiApplyFilter($query, $target, 'in', $value)) {
                return JsonApiResponse::error(400, 'Invalid Filter', "Invalid value for '$column'", null);
            }
        }
        if ($sort = request()->input('sort')) {
            foreach (explode(',', $sort) as $part) {
                $column = ltrim($part, '-');
                if (!in_array($column, $sortable)) {
                    return JsonApiResponse::error(400, 'Invalid Sort', "Cannot sort on '$column'", null);
                }
                $query->orderBy("$table.$column", str_starts_with($part, '-') ? 'desc' : 'asc');
            }
        } else {
            // Stable order for paging when the client does not sort
            $query->orderBy("$table." . $this->crud->model->getKeyName());
        }
        $max = (int)config('bl-backpack.api.json_api.max_page_size', 100);
        $size = min(max((int)request()->input('page.size', config('bl-backpack.api.json_api.page_size', 25)), 1), $max);
        $number = max((int)request()->input('page.number', 1), 1);
        $total = (clone $query)->toBase()->getCountForPagination();
        $last = max((int)ceil($total / $size), 1);
        [$relations, $methods] = $this->jsonApiSplitIncludes($includes);
        $entries = $query->with($relations)->forPage($number, $size)->get();
        $this->jsonApiLoadMethodIncludes($entries, $methods);

        $link = fn(int $page) => $this->jsonApiBaseUrl() . '?' . http_build_query(
            array_replace_recursive(request()->query(), ['page' => ['number' => $page, 'size' => $size]]));
        $count = $entries->count();
        $document = [
            'data' => $entries->map(fn($entry) => $this->jsonApiResource($entry))->all(),
            'meta' => [
                'total' => $total,
                'current_page' => $number,
                'per_page' => $size,
                'last_page' => $last,
                'from' => $count ? ($number - 1) * $size + 1 : null,
                'to' => $count ? ($number - 1) * $size + $count : null,
            ],
            'links' => [
                'self' => $link($number),
                'first' => $link(1),
                'prev' => $number > 1 ? $link($number - 1) : null,
                'next' => $number < $last ? $link($number + 1) : null,
                'last' => $link($last),
            ],
        ];
        if ($includes) {
            $document['included'] = $this->jsonApiIncludedResources($entries, $includes);
        }
        return JsonApiResponse::document($document);
    }
}
