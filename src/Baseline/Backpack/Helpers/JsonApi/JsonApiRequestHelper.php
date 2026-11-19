<?php

namespace Baseline\Backpack\Helpers\JsonApi;

use Illuminate\Http\Request;

class JsonApiRequestHelper
{
    public const MEDIA_TYPE = 'application/vnd.api+json';

    public static function isJsonApi(?Request $request = null): bool
    {
        $request ??= request();
        return str_contains((string)$request->header('Accept'), self::MEDIA_TYPE)
            || str_contains((string)$request->header('Content-Type'), self::MEDIA_TYPE);
    }

    /** A JSON:API PATCH only changes what it sends; PUT stays a full update */
    public static function isPartialUpdate(?Request $request = null): bool
    {
        $request ??= request();
        return self::isJsonApi($request) && $request->isMethod('PATCH');
    }

    /** Keeps only the rules of fields present in the input, so omitted fields are neither required nor validated */
    public static function narrowRulesToInput(array $rules, array $input): array
    {
        return array_filter(
            $rules,
            fn($attributeRules, $attribute) => array_key_exists(explode('.', (string)$attribute)[0], $input),
            ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * Merges the request body into the request input, according to the inputFormatType() of the request:
     * 'jsonapi' flattens a JSON:API resource object into normal input (relationships to-one are mapped to "<name>_id" and "<name>_type", the latter kept only if the rules list it, as for a polymorphic relation,
     * to-many to "<name>" as an array of ids). Any other format ('json', the default) takes the body as straight key value pairs.
     *
     * @param string $inputFormat the inputFormatType() of the form request validating the body, see inputFormatOf()
     * @return array|null error details when the payload is invalid (status, detail, pointer)
     */
    public static function mergeInput(
        string $type,
        bool $updating,
        $routeId = null,
        array $rules = [],
        array $serverManagedFields = [],
        string $inputFormat = 'json'
    ): ?array
    {
        $request = request();
        if ($inputFormat !== 'jsonapi') {
            $input = $request->all();
            if ($error = self::checkInput($input, $input, [], $rules, $serverManagedFields, '')) {
                return $error;
            }
            self::replaceInput(self::filterInputByRules($input, $rules));
            return null;
        }

        $data = $request->json('data');
        if (!is_array($data)) {
            return ['status' => 400, 'detail' => 'The request must contain a primary "data" object', 'pointer' => '/data'];
        }
        if (($data['type'] ?? null) !== $type) {
            return ['status' => 409, 'detail' => "The resource type must be '$type'", 'pointer' => '/data/type'];
        }
        $attributes = $data['attributes'] ?? [];
        if (!is_array($attributes)) {
            return ['status' => 400, 'detail' => 'The resource attributes must be an object', 'pointer' => '/data/attributes'];
        }
        $input = $attributes;
        $pointers = [];
        foreach ($data['relationships'] ?? [] as $name => $relationship) {
            $related = $relationship['data'] ?? null;
            if (is_array($related) && array_is_list($related)) {
                $input[$name] = array_column($related, 'id');
                $pointers[$name] = '/data/relationships/' . $name;
            } else {
                $input[$name . '_id'] = $related['id'] ?? null;
                if (isset($related['type'])) {
                    // only kept when the rules know it, as for a polymorphic relation (<name>_type)
                    $input[$name . '_type'] = $related['type'];
                    $pointers[$name . '_type'] = '/data/relationships/' . $name;
                }
                $pointers[$name . '_id'] = '/data/relationships/' . $name;
            }
        }
        if ($error = self::checkInput($attributes, $input, $pointers, $rules, $serverManagedFields, '/data/attributes')) {
            return $error;
        }
        $input = self::filterInputByRules($input, $rules);
        if ($updating) {
            if (!isset($data['id'])) {
                return ['status' => 400, 'detail' => 'The resource id is required', 'pointer' => '/data/id'];
            }
            if ((string)$data['id'] !== (string)$routeId) {
                return ['status' => 409, 'detail' => 'The resource id does not match the endpoint', 'pointer' => '/data/id'];
            }
            $input['id'] = $data['id'];
        } else {
            // client generated ids are not supported
            unset($input['id']);
            if (isset($data['id'])) {
                return ['status' => 403, 'detail' => 'Client generated ids are not supported', 'pointer' => '/data/id'];
            }
        }
        self::replaceInput($input);
        self::setInputPointers($pointers);
        return null;
    }

    /**
     * Input field => json pointer of the JSON:API member it came from, for validation errors.
     * Relationships map to '/data/relationships/<name>', attributes are resolved by the caller.
     */
    public static function setInputPointers(array $pointers): void
    {
        request()->attributes->set('jsonapi.input_pointers', $pointers);
    }

    public static function inputPointers(): array
    {
        return (array)request()->attributes->get('jsonapi.input_pointers', []);
    }

    /**
     * The inputFormatType() of a request when it has one, 'json' otherwise.
     */
    public static function inputFormatOf(object $request): string
    {
        if (!method_exists($request, 'inputFormatType')) {
            return 'json';
        }
        return (string)$request->inputFormatType();
    }

    /**
     * Refuses the tenant foreign key, server managed fields and attributes the rules don't know.
     *
     * @param array $attributes the input as sent, checked for unknown attributes
     * @param array $input the input to check for the tenant and server managed fields
     * @param string $pointerPrefix the json pointer of the input ('/data/attributes' for JSON:API, '' for plain json)
     */
    private static function checkInput(
        array $attributes,
        array $input,
        array $pointers,
        array $rules,
        array $serverManagedFields,
        string $pointerPrefix
    ): ?array
    {
        $tenantForeignKey = config('tenant.foreign_key');
        if ($tenantForeignKey !== null && array_key_exists($tenantForeignKey, $input)) {
            return [
                'status' => 403,
                'detail' => "The tenant foreign key cannot be written through the API",
                'pointer' => $pointers[$tenantForeignKey] ?? $pointerPrefix . '/' . $tenantForeignKey,
            ];
        }
        foreach ($serverManagedFields as $field) {
            if (array_key_exists($field, $input)) {
                return [
                    'status' => 403,
                    'detail' => "The '$field' field is set by the server and cannot be written through the API",
                    'pointer' => $pointers[$field] ?? $pointerPrefix . '/' . $field,
                ];
            }
        }
        if ($unknown = self::unknownAttributePath($attributes, $rules)) {
            $pointer = $pointerPrefix . '/' . implode('/', array_map(
                fn($part) => str_replace(['~', '/'], ['~0', '~1'], (string)$part),
                $unknown
            ));
            return [
                'status' => 400,
                'detail' => "The attribute '" . implode('.', $unknown) . "' is not allowed",
                'pointer' => $pointer,
            ];
        }
        return null;
    }

    private static function replaceInput(array $input): void
    {
        request()->json()->replace($input);
        request()->merge($input);
    }

    public static function filterInputByRules(array $input, array $rules, bool $includeConfirmed = true): array
    {
        $paths = [];
        foreach ($rules as $attribute => $attributeRules) {
            $paths[] = explode('.', (string)$attribute);
            if ($includeConfirmed && self::hasConfirmedRule($attributeRules)) {
                $paths[] = explode('.', (string)$attribute . '_confirmation');
            }
        }
        return self::filterByRulePaths($input, $paths);
    }

    private static function unknownAttributePath(array $attributes, array $rules): ?array
    {
        $paths = [];
        foreach ($rules as $attribute => $attributeRules) {
            $paths[] = explode('.', (string)$attribute);
            if (self::hasConfirmedRule($attributeRules)) {
                $paths[] = explode('.', (string)$attribute . '_confirmation');
            }
        }
        return self::findUnknownPath($attributes, $paths);
    }

    private static function findUnknownPath(array $input, array $paths, array $prefix = []): ?array
    {
        foreach ($input as $key => $value) {
            $matchingPaths = [];
            $allowedValue = false;
            foreach ($paths as $path) {
                if (!$path || ($path[0] !== '*' && (string)$path[0] !== (string)$key)) {
                    continue;
                }
                if (count($path) === 1) {
                    $allowedValue = true;
                    break;
                }
                $matchingPaths[] = array_slice($path, 1);
            }
            if (!$allowedValue && !$matchingPaths) {
                return [...$prefix, $key];
            }
            if (!$allowedValue && is_array($value)) {
                if ($unknown = self::findUnknownPath($value, $matchingPaths, [...$prefix, $key])) {
                    return $unknown;
                }
            }
        }
        return null;
    }

    private static function hasConfirmedRule(mixed $rules): bool
    {
        if (is_string($rules)) {
            foreach (explode('|', $rules) as $rule) {
                if (explode(':', $rule, 2)[0] === 'confirmed') {
                    return true;
                }
            }
        } elseif (is_array($rules)) {
            foreach ($rules as $rule) {
                if (self::hasConfirmedRule($rule)) {
                    return true;
                }
            }
        }
        return false;
    }

    private static function filterByRulePaths(array $input, array $paths): array
    {
        $filtered = [];
        foreach ($input as $key => $value) {
            $matchingPaths = [];
            $allowWholeValue = false;
            foreach ($paths as $path) {
                if (!$path || ($path[0] !== '*' && (string)$path[0] !== (string)$key)) {
                    continue;
                }
                if (count($path) === 1) {
                    $allowWholeValue = true;
                    break;
                }
                $matchingPaths[] = array_slice($path, 1);
            }
            if ($allowWholeValue) {
                $filtered[$key] = $value;
            } elseif ($matchingPaths && is_array($value)) {
                $filtered[$key] = self::filterByRulePaths($value, $matchingPaths);
            }
        }
        return $filtered;
    }
}
