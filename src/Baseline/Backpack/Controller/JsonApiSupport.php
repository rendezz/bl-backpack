<?php

namespace Baseline\Backpack\Controller;

use Baseline\Backpack\JsonApi\ApiAttributes;
use Baseline\Backpack\JsonApi\JsonApiRequest;
use Baseline\Backpack\JsonApi\JsonApiResource;
use Baseline\Backpack\Responses\JsonApi\JsonApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Lets the CRUD operations answer JSON:API requests (Accept: application/vnd.api+json)
 * on the same routes, reusing the existing security, vetos and hooks.
 *
 * The api is default deny: a controller must declare what it exposes, otherwise every JSON:API request is a 403.
 *  - apiAttributes(): array, the allowlist of attributes returned (same format as fetch_attributes of the FetchOperation,
 *    e.g. ['name', 'email', 'status' => fn($entry) => $entry->status->label()]). Use [] to expose only the id.
 *    Hidden/sensitive looking attributes are refused unless listed in $json_api_allow_sensitive.
 *  - or $json_api_transformer: class with transform($entry): array (you are then responsible for what it returns)
 *
 * JSON:API writes only accept input names declared by the operation's form request or CRUD validation rules;
 * model fillable rules and request validation still apply. The tenant foreign key is never writable.
 *  - $json_api_filterable / $json_api_sortable: columns to filter/sort on; dotted relationship filter paths must be explicitly listed
 *  - $json_api_allow_sensitive: attribute names which are allowed to be exposed even though they look sensitive
 */
trait JsonApiSupport
{
    protected function isJsonApi(): bool
    {
        return JsonApiRequest::isJsonApi();
    }

    /**
     * Merges the JSON:API payload into the request input, returns an error response if its invalid
     */
    protected function prepareJsonApiInput(bool $updating, ?array &$rules = null, ?array &$serverManagedFields = null)
    {
        if ($error = $this->jsonApiGate()) {
            return $error;
        }
        $rules ??= $this->jsonApiWriteRules($updating);
        $serverManagedFields ??= $this->jsonApiServerManagedFields($updating);
        $error = JsonApiRequest::mergeInput(
            $this->basename,
            $updating,
            $updating ? $this->getId() : null,
            $rules,
            $serverManagedFields
        );
        if ($error) {
            return JsonApiResponse::error($error['status'], 'Invalid Request', $error['detail'], $error['pointer']);
        }
        return null;
    }

    /** The active operation's form request and CRUD validation rules */
    protected function jsonApiWriteRules(bool $updating): array
    {
        $rules = (array)$this->crud->getOperationSetting('validationRules');
        if ($formRequestClass = $this->crud->getFormRequest()) {
            // not resolved through the container, that would validate the unflattened JSON:API payload
            $formRequest = (new $formRequestClass)->createFrom(request());
            $operationMethod = $updating ? 'getUpdateRules' : 'getCreateRules';
            $formRules = method_exists($formRequest, $operationMethod)
                ? $formRequest->$operationMethod()
                : $formRequest->rules();
            $rules = array_merge_recursive($formRules, $rules);
        }
        return $rules;
    }

    protected function jsonApiServerManagedFields(bool $updating): array
    {
        if ($updating || $this->basename == config('tenant.relation')) {
            return [];
        }
        return array_keys($this->parentInput());
    }

    protected function withJsonApiStrippedRequest(
        string $operation,
        array $rules,
        \Closure $callback,
        array $serverManagedFields = []
    ): mixed
    {
        $previous = $this->crud->getOperationSetting('strippedRequest', $operation);
        $keyName = $this->crud->model->getKeyName();
        $this->crud->setOperationSetting('strippedRequest', function ($request) use ($rules, $keyName, $serverManagedFields) {
            $allInput = $request->json()->all();
            $input = JsonApiRequest::filterInputByRules($allInput, $rules, false);
            foreach ($serverManagedFields as $field) {
                if (array_key_exists($field, $allInput)) {
                    $input[$field] = $allInput[$field];
                }
            }
            unset($input[$keyName]);
            return $input;
        }, $operation);

        try {
            return $callback();
        } finally {
            $this->crud->setOperationSetting('strippedRequest', $previous, $operation);
        }
    }

    /** The declared allowlist of attributes, null if the controller hasn't declared one */
    protected function jsonApiAttributes(): ?array
    {
        if (!method_exists($this, 'apiAttributes')) {
            return null;
        }
        $attributes = $this->apiAttributes();
        $operation = request()->route()?->getAction('operation');
        if (!in_array($operation, ['list', 'create', 'update'], true)
            || !isset($this->basename)
            || !isset($this->crud->model)) {
            return $attributes;
        }

        $modelKey = $this->crud->model->getKeyName();
        $tenantKey = config('tenant.foreign_key');
        $attributeNames = ApiAttributes::names($attributes);
        foreach (array_keys($this->parentInput()) as $field) {
            if ($field === $modelKey || $field === $tenantKey || in_array($field, $attributeNames, true)) {
                continue;
            }
            $attributes[] = $field;
            $attributeNames[] = $field;
        }
        return $attributes;
    }

    /** The value of one of the optional $json_api_* controller properties, the default if the controller doesn't declare it */
    protected function jsonApiProperty(string $name, mixed $default = null): mixed
    {
        return property_exists($this, $name) ? ($this->$name ?? $default) : $default;
    }

    protected function jsonApiTransformer(): ?object
    {
        $class = $this->jsonApiProperty('json_api_transformer');
        return $class ? new $class() : null;
    }

    /** Attribute names which may be exposed even though they look sensitive */
    protected function jsonApiAllowsSensitive(string $attribute): bool
    {
        return in_array($attribute, (array)$this->jsonApiProperty('json_api_allow_sensitive', []), true);
    }

    /** The exposed attributes which are hidden/sensitive looking and not explicitly allowed */
    protected function jsonApiUnsafeAttributes(Model $model): array
    {
        $attributes = $this->jsonApiAttributes();
        $allowed = (array)$this->jsonApiProperty('json_api_allow_sensitive', []);
        return $attributes === null ? [] : ApiAttributes::unsafe($attributes, $model, $allowed);
    }

    /**
     * Nothing is exposed through the api until the controller declares it, returns the error response if it hasn't
     */
    protected function jsonApiGate()
    {
        if ($this->jsonApiAttributes() === null && !$this->jsonApiTransformer()) {
            Log::warning("Refused an api request for '{$this->basename}', " . static::class . " has no apiAttributes() or \$json_api_transformer");
            return JsonApiResponse::error(403, 'Forbidden', 'This resource is not available through the API');
        }
        if ($unsafe = $this->jsonApiUnsafeAttributes($this->crud->model)) {
            // this is a developer mistake, so fail loudly instead of returning a partial answer
            throw new \LogicException(static::class . '::apiAttributes() exposes sensitive attributes [' . implode(', ', $unsafe)
                . '], remove them or list them in $json_api_allow_sensitive');
        }
        return null;
    }

    /** The api url of this resource: the admin route with the admin prefix swapped for the api prefix */
    protected function jsonApiBaseUrl(): string
    {
        $path = trim(parse_url($this->crud->route, PHP_URL_PATH) ?: '', '/');
        $admin = trim(config('backpack.base.route_prefix', 'admin'), '/');
        $path = preg_replace('%^' . preg_quote($admin, '%') . '(/|$)%', '', $path);
        return url(trim(trim(config('bl-backpack.api.prefix', 'api'), '/') . '/' . $path, '/'));
    }

    protected function jsonApiResource(Model $entry): array
    {
        $resource = JsonApiResource::make($entry, $this->basename, $this->jsonApiTransformer(), $this->jsonApiBaseUrl(), $this->jsonApiAttributes());
        $fields = request()->input('fields.' . $this->basename);
        if ($fields) {
            $resource['attributes'] = (object)array_intersect_key((array)$resource['attributes'], array_flip(explode(',', $fields)));
        }
        return $resource;
    }

    protected function jsonApiEntryResponse(?Model $entry, int $status = 200)
    {
        if ($error = $this->jsonApiGate()) {
            return $error;
        }
        if (!$entry) {
            return JsonApiResponse::error(500, 'Server Error', 'The entry could not be loaded');
        }
        $headers = $status == 201 ? ['Location' => $this->jsonApiBaseUrl() . '/' . $entry->getKey()] : [];
        return JsonApiResponse::document(['data' => $this->jsonApiResource($entry)], $status, $headers);
    }

    /** Columns which can be filtered/sorted on, never more than what is exposed */
    private function jsonApiQueryColumns(string $property): array
    {
        $key = $this->crud->model->getKeyName();
        $declared = $this->jsonApiProperty($property);
        $attributes = $this->jsonApiAttributes();
        if ($attributes === null) {
            // transformer only, nothing tells us what is exposed, so only what the controller explicitly lists
            return is_array($declared) ? $declared : [$key];
        }
        $exposed = array_merge([$key], ApiAttributes::columns($attributes));
        $columns = Schema::getColumnListing($this->crud->model->getTable());
        $allowed = is_array($declared) ? $declared : $exposed;
        $queryColumns = array_intersect($allowed, $exposed, $columns);
        if ($property === 'json_api_filterable' && is_array($declared)) {
            $queryColumns = array_merge(
                $queryColumns,
                array_filter($declared, fn($path) => is_string($path) && str_contains($path, '.'))
            );
        }
        return array_values(array_unique($queryColumns));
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

        if (!in_array($column, Schema::getColumnListing($model->getTable()), true)) {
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
                    $builder->where($column, 'like', '%' . (string)$value . '%');
                    break;
                case 'starts':
                    $builder->where($column, 'like', (string)$value . '%');
                    break;
                case 'ends':
                    $builder->where($column, 'like', '%' . (string)$value);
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

    protected function jsonApiCollectionResponse()
    {
        if ($error = $this->jsonApiGate()) {
            return $error;
        }
        if (request()->has('include')) {
            return JsonApiResponse::error(400, 'Unsupported Parameter', 'Includes are not supported', null);
        }
        $filterable = $this->jsonApiQueryColumns('json_api_filterable');
        $sortable = $this->jsonApiQueryColumns('json_api_sortable');
        $table = $this->crud->model->getTable();
        $query = clone $this->crud->query;

        foreach ((array)request()->input('filter', []) as $column => $value) {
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
        }
        $max = (int)config('bl-backpack.api.json_api.max_page_size', 100);
        $size = min(max((int)request()->input('page.size', config('bl-backpack.api.json_api.page_size', 25)), 1), $max);
        $number = max((int)request()->input('page.number', 1), 1);
        $total = (clone $query)->toBase()->getCountForPagination();
        $last = max((int)ceil($total / $size), 1);
        $entries = $query->forPage($number, $size)->get();

        $link = fn(int $page) => $this->jsonApiBaseUrl() . '?' . http_build_query(
                array_replace_recursive(request()->query(), ['page' => ['number' => $page, 'size' => $size]]));
        return JsonApiResponse::document([
            'data' => $entries->map(fn($entry) => $this->jsonApiResource($entry))->all(),
            'meta' => ['total' => $total],
            'links' => [
                'self' => $link($number),
                'first' => $link(1),
                'prev' => $number > 1 ? $link($number - 1) : null,
                'next' => $number < $last ? $link($number + 1) : null,
                'last' => $link($last),
            ],
        ]);
    }
}
