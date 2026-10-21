<?php

namespace Baseline\Backpack\Controller;

use Baseline\Backpack\ApiSpec\ApiSpecBuilder;
use Baseline\Backpack\Helpers\ControllerHelper;
use Baseline\Backpack\JsonApi\ApiAttributes;
use Baseline\Backpack\JsonApi\JsonApiRequest;
use Baseline\Backpack\JsonApi\JsonApiResource;
use Baseline\Backpack\JsonApi\OperationRequest;
use Baseline\Backpack\Responses\JsonApi\JsonApiResponse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Log;

/**
 * Shared JSON:API controller behavior: request detection, exposure gates,
 * resource serialization, and common response construction.
 *
 * Operation traits layer on top of this contract:
 * JsonApiListSupport for collection querying, JsonApiShowSupport for single-resource reads,
 * JsonApiWriteSupport for create/update request handling, and JsonApiSecretSupport for secret responses.
 */
trait JsonApiSupport
{
    protected array $apiDocumentationRegistry = [];

    protected function registerApiDocumentation(string $operation, string $documentation): void
    {
        $this->apiDocumentationRegistry[$operation] = $documentation;
    }

    public function apiDocumentation(?string $operation = null): string
    {
        if($operation === null) {
            if(method_exists($this, 'apiCollectionDocumentation')) {
                return $this->apiCollectionDocumentation();
            } else {
                return $this->apiDocumentationRegistry['__collection'] ?? "This API collection allows you to manage " . $this->jsonApiEntityName() . " resources, please see the individual operation documentation for details.";
            }
        }
        return $this->apiDocumentationRegistry[$operation];
    }

    protected function registerApiCollectionDocumentation(string $documentation): void
    {
        $this->apiDocumentationRegistry['__collection'] = $documentation;
    }

    protected function jsonApiEntityName(string $fallback = 'resource'): string
    {
        try {
            if(property_exists($this,'crud') && ($this->crud?->entity_name !== 'entry' && $this->crud?->entity_name !== null)) {
                return $this->crud?->entity_name;
            } elseif (property_exists($this,'basename') && $crudConfig = ControllerHelper::getControllerConfigByBasename($this->basename)) {
                return ($crudConfig['entity_name_strings'] ?? [])[0] ?? $fallback;
            } else {
                return $fallback;
            }
        } catch (\Throwable $e) {
            Log::error("Failed to determine API entity name for controller " . static::class . ": " . $e->getMessage(), ['exception' => $e]);
        }
        return $fallback;
    }

    protected function isJsonApi(): bool
    {
        return JsonApiRequest::isJsonApi();
    }

    protected function not_json_abort(): void
    {
        if (!$this->isJsonApi()) {
            abort(JsonApiResponse::error(
                415,
                'Unsupported Media Type',
                'This operation requires JSON:API.'
            ));
        }
    }

    /** Operation specific allowlist, registered from the operation's setup{Operation}Defaults() method */
    protected array $attributesRegistry = [];
    /** Manual json schema types for registered attributes which are not model columns, by operation then attribute */
    protected array $apiAttributeTypesRegistry = [];

    /**
     * Registers what the api exposes for an operation. $types maps an attribute name to a json schema, for attributes
     * which aren't model columns (or whose column type is not what the api should document), e.g.
     * registerApiAttributes('show', ['name', 'is_archived' => fn($entry) => ...], ['is_archived' => ['type' => 'boolean']])
     * $many says whether the operation returns a list of entries (true) or a single one (false), it defaults to true
     * for 'list' and false for any other operation. It is only used to document the response in the api spec.
     */
    protected function registerApiAttributes(string $operation, array $attributes, array $types = [], ?bool $many = null): void
    {
        $this->attributesRegistry[$operation] = $attributes;
        $this->apiAttributeTypesRegistry[$operation] = $types;
        if ($many !== null) {
            $this->apiCardinalityRegistry[$operation] = $many;
        }
    }

    /** The form request class of an operation, by operation */
    protected array $apiRequestRegistry = [];

    /**
     * Registers the form request of an operation, from its setup{Operation}Defaults() method. The api spec reads the
     * body of the operation from its rules and the operation validates against it with validateApiRequest(). Not for
     * create and update, which use $this->crud->setValidation().
     *
     * @param class-string<FormRequest> $requestClass
     */
    protected function registerApiRequest(string $operation, string $requestClass): void
    {
        if (in_array($operation, OperationRequest::CRUD_OPERATIONS)) {
            throw new \LogicException("The $operation operation validates with \$this->crud->setValidation(), not registerApiRequest()");
        }
        if (!is_subclass_of($requestClass, FormRequest::class)) {
            throw new \InvalidArgumentException("$requestClass is not a FormRequest");
        }
        $this->apiRequestRegistry[$operation] = $requestClass;
    }

    /** The form request class the operation registered, null if it didn't */
    public function jsonApiRequestClass(?string $operation = null): ?string
    {
        $operation ??= request()->route()?->getAction('operation');
        return $this->apiRequestRegistry[$operation] ?? null;
    }

    /**
     * Validates the current request (the query parameters of a GET, the body of a POST/PUT/PATCH) against the form request the operation registered with registerApiRequest(), and
     * returns the validated input. A JSON:API body is flattened into normal input first (attributes, and
     * relationships as <name>_id), refusing attributes the rules don't know. A document that is not valid is answered
     * with the JSON:API error and a failed validation throws the usual ValidationException.
     *
     * Call it from the operation's method: $input = $this->validateApiRequest();
     */
    protected function validateApiRequest(?string $operation = null): array
    {
        $operation ??= request()->route()?->getAction('operation');
        $class = $this->jsonApiRequestClass($operation)
            ?? throw new \LogicException(static::class . " has no api request registered for '$operation', use registerApiRequest()");
        $formRequest = $class::createFrom(request());
        $formRequest->setContainer(app())->setRedirector(app('redirect'));
        if (in_array(request()->method(), ApiSpecBuilder::BODY_METHODS) && $this->isJsonApi()) {
            $error = JsonApiRequest::mergeInput($this->basename, false, null, OperationRequest::rules($formRequest, $operation));
            if ($error) {
                abort(JsonApiResponse::error($error['status'], 'Invalid Request', $error['detail'], $error['pointer']));
            }
            $formRequest = $class::createFrom(request());
            $formRequest->setContainer(app())->setRedirector(app('redirect'));
        }
        $formRequest->validateResolved();
        return $formRequest->validated();
    }

    /** Whether the operation's resultset is a list (true) or a single entry (false), by operation */
    protected array $apiCardinalityRegistry = [];

    /** Whether the operation returns a list of entries. $many of registerApiAttributes(), default: only 'list' does */
    public function jsonApiOperationIsList(?string $operation = null): bool
    {
        $operation ??= request()->route()?->getAction('operation');
        return $this->apiCardinalityRegistry[$operation] ?? $operation === 'list';
    }

    /** The operations which have registered attributes */
    public function jsonApiOperations(): array
    {
        return array_keys($this->attributesRegistry);
    }

    /** The manual json schema types of an operation's registered attributes, by attribute name */
    public function jsonApiAttributeTypes(?string $operation = null): array
    {
        $operation ??= request()->route()?->getAction('operation');
        return $this->apiAttributeTypesRegistry[$operation] ?? [];
    }

    /**
     * The allowlist of attributes for an operation (defaults to the current request's operation). Empty when the
     * operation hasn't registered any, so only the id is exposed.
     */
    protected function jsonApiAttributes(?string $operation = null): array
    {
        $operation ??= request()->route()?->getAction('operation');
        $attributes = $this->attributesRegistry[$operation] ?? [];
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

    /** The value of one of the optional $json_api_* controller properties */
    protected function jsonApiProperty(string $name, mixed $default = null): mixed
    {
        return property_exists($this, $name) ? ($this->$name ?? $default) : $default;
    }

    protected function jsonApiTransformer(): ?object
    {
        $class = $this->jsonApiProperty('json_api_transformer');
        return $class ? new $class() : null;
    }

    /** The attributes the api may expose although they look sensitive, from $crud_config['json_api_allow_sensitive'] */
    public static function jsonApiSensitiveAllowlist(): array
    {
        return isset(static::$crud_config) ? (array)(static::$crud_config['json_api_allow_sensitive'] ?? []) : [];
    }

    /** The exposed attributes which are hidden/sensitive looking and not explicitly allowed */
    protected function jsonApiUnsafeAttributes(Model $model): array
    {
        return ApiAttributes::unsafe($this->jsonApiAttributes(), $model, static::jsonApiSensitiveAllowlist());
    }

    protected function jsonApiGate()
    {
        if ($unsafe = $this->jsonApiUnsafeAttributes($this->crud->model)) {
            throw new \LogicException(static::class . ' registers sensitive api attributes [' . implode(', ', $unsafe)
                . '], remove them or list them in $crud_config[\'json_api_allow_sensitive\']');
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

    /**
     * @param Model|array $entry a model, or an associative array of attributes
     * @param int|string $counter the id used for an array without an 'id' key
     */
    protected function jsonApiResource(Model|array $entry, int|string $counter = 1): array
    {
        $resource = JsonApiResource::make($entry, $this->basename, $this->jsonApiTransformer(), $this->jsonApiBaseUrl(), $this->jsonApiAttributes(), $counter);
        return $this->jsonApiSparseFields($resource);
    }

    /** Same transformer and attribute restriction as a model; the array's keys act as its attributes. */
    protected function jsonApiArrayResource(array $entry, int|string $counter = 1): array
    {
        return $this->jsonApiResource($entry, $counter);
    }

    protected function jsonApiSparseFields(array $resource): array
    {
        $fields = request()->input('fields.' . $this->basename);
        if ($fields) {
            $resource['attributes'] = (object)array_intersect_key((array)$resource['attributes'], array_flip(explode(',', $fields)));
        }
        return $resource;
    }

    /**
     * Single entry response. For a collection use jsonApiCollectionEntriesResponse().
     */
    protected function jsonApiEntryResponse(Model|array|null $entry, int $status = 200)
    {
        if ($error = $this->jsonApiGate()) {
            return $error;
        }
        if (!$entry) {
            return JsonApiResponse::error(500, 'Server Error', 'The entry could not be loaded');
        }
        $id = $entry instanceof Model ? $entry->getKey() : ($entry['id'] ?? 1);
        $headers = $status == 201 ? ['Location' => $this->jsonApiBaseUrl() . '/' . $id] : [];
        return JsonApiResponse::document(['data' => $this->jsonApiResource($entry)], $status, $headers);
    }

    /**
     * Collection response. Each item is a Model (id is its key) or an associative array (id is its 'id' key,
     * or its position when there is none).
     *
     * @param iterable<Model|array> $entries
     */
    protected function jsonApiCollectionEntriesResponse(iterable $entries, int $status = 200)
    {
        if ($error = $this->jsonApiGate()) {
            return $error;
        }
        $data = [];
        $position = 1;
        foreach ($entries as $entry) {
            $data[] = $this->jsonApiResource($entry, $position++);
        }
        return JsonApiResponse::document(['data' => $data], $status);
    }
}
