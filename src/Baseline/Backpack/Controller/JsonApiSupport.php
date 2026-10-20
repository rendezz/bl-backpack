<?php

namespace Baseline\Backpack\Controller;

use Baseline\Backpack\Helpers\ControllerHelper;
use Baseline\Backpack\JsonApi\ApiAttributes;
use Baseline\Backpack\JsonApi\JsonApiRequest;
use Baseline\Backpack\JsonApi\JsonApiResource;
use Baseline\Backpack\Responses\JsonApi\JsonApiResponse;
use Illuminate\Database\Eloquent\Model;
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

    /** The exposed attributes which are hidden/sensitive looking and not explicitly allowed */
    protected function jsonApiUnsafeAttributes(Model $model): array
    {
        $attributes = $this->jsonApiAttributes();
        $allowed = (array)$this->jsonApiProperty('json_api_allow_sensitive', []);
        return $attributes === null ? [] : ApiAttributes::unsafe($attributes, $model, $allowed);
    }

    protected function jsonApiGate()
    {
        if ($this->jsonApiAttributes() === null && !$this->jsonApiTransformer()) {
            Log::warning("Refused an api request for '{$this->basename}', " . static::class . " has no apiAttributes() or \$json_api_transformer");
            return JsonApiResponse::error(403, 'Forbidden', 'This resource is not available through the API');
        }
        if ($unsafe = $this->jsonApiUnsafeAttributes($this->crud->model)) {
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
}
