<?php

namespace Baseline\Backpack\ApiSpec;

use Baseline\Backpack\Helpers\JsonApi\JsonApiRequestHelper;
use Illuminate\Support\Str;

/** Turns the description of ApiSpecBuilder into a Postman v2.1 collection and environment */
class PostmanRenderer
{
    /** @param string $variablePrefix prefix of the environment and collection variables, e.g. bl_backpack_ */
    public function __construct(private readonly string $variablePrefix = ApiSpecBuilder::VARIABLE_PREFIX)
    {
    }

    private function variable(string $name): string
    {
        return $this->variablePrefix . $name;
    }

    public function collection(array $spec, string $name): array
    {
        $authFolder = [
            'name' => 'Auth',
            'item' => array_map(fn($e) => $this->withDocs($this->authItem($e, $spec['auth_example'] ?? [], $spec['token_key'] ?? 'token'), $e), $spec['auth']),
        ];
        if (!empty($spec['auth_documentation'])) {
            $authFolder['description'] = $spec['auth_documentation'];
        }
        $items = [$authFolder];
        $variables = [];
        $variableNames = [];
        foreach ($spec['resources'] as $basename => $resource) {
            foreach ($resource['endpoints'] as $endpoint) {
                foreach ($endpoint['parameters'] as $parameter) {
                    if (!in_array($parameter, $variableNames, true)) {
                        $variables[] = ['key' => $parameter, 'value' => '', 'type' => 'string'];
                        $variableNames[] = $parameter;
                    }
                }
            }
            if (!in_array($basename, $variableNames, true)) {
                $variables[] = ['key' => $basename, 'value' => '', 'type' => 'string'];
                $variableNames[] = $basename;
            }
            foreach (['create', 'update'] as $operation) {
                foreach ($resource[$operation] ?? [] as $field) {
                    if ($operation === 'create' && ($field['kind'] ?? null) === 'to-one') {
                        $variable = $field['relation'];
                        if (!in_array($variable, $variableNames, true)) {
                            $variables[] = ['key' => $variable, 'value' => '', 'type' => 'string'];
                            $variableNames[] = $variable;
                        }
                    }
                    if (($field['kind'] ?? null) !== 'attribute') {
                        continue;
                    }
                    $variable = $basename . '_' . $field['name'];
                    if (!in_array($variable, $variableNames, true)) {
                        $value = ApiSpecBuilder::exampleValue($field['schema'] ?? []);
                        $variables[] = [
                            'key' => $variable,
                            'value' => is_string($value) ? $value : json_encode($value),
                            'type' => 'string',
                        ];
                        $variableNames[] = $variable;
                    }
                }
            }
            $folder = [
                'name' => Str::headline($basename),
                'item' => array_map(fn($e) => $this->withDocs($this->crudItem($e, $basename, $resource), $e), $resource['endpoints']),
            ];
            $items[] = $this->withDocs($folder, $resource);
        }
        return [
            'info' => [
                'name' => $name,
                'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
            ],
            'variable' => $variables,
            'auth' => ['type' => 'bearer', 'bearer' => [['key' => 'token', 'value' => '{{' . $this->variable('token') . '}}', 'type' => 'string']]],
            'item' => $items,
        ];
    }

    /** Adds the documentation link to the description of an item or folder */
    private function withDocs(array $item, array $source): array
    {
        $descriptions = [];
        if (!empty($source['documentation'])) {
            $descriptions[] = $source['documentation'];
        }
        if (!empty($source['docs'])) {
            $descriptions[] = 'Documentation: ' . $source['docs'];
        }
        if ($descriptions) {
            $item['description'] = implode("\n\n", $descriptions);
            if (isset($item['request'])) {
                $item['request']['description'] = $item['description'];
            }
        }
        return $item;
    }

    public function environment(string $name, string $baseUrl): array
    {
        return [
            'name' => $name,
            'values' => [
                ['key' => $this->variable('base_url'), 'value' => $baseUrl, 'type' => 'default', 'enabled' => true],
                ['key' => $this->variable('username'), 'value' => '', 'type' => 'default', 'enabled' => true],
                ['key' => $this->variable('password'), 'value' => '', 'type' => 'secret', 'enabled' => true],
                ['key' => $this->variable('token'), 'value' => '', 'type' => 'secret', 'enabled' => true],
            ],
            '_postman_variable_scope' => 'environment',
        ];
    }

    private function request(array $endpoint, ?array $body = null, array $query = [], array $unquotedVariables = [], string $format = 'jsonapi'): array
    {
        $path = array_map(function ($segment) {
            if (preg_match('/^\{(\w+)\}$/', $segment, $m)) {
                return '{{' . $m[1] . '}}';
            }
            return $segment;
        }, explode('/', $endpoint['uri']));
        $request = [
            'method' => $endpoint['method'],
            'header' => [['key' => 'Accept', 'value' => JsonApiRequestHelper::MEDIA_TYPE]],
            'url' => [
                'raw' => '{{' . $this->variable('base_url') . '}}/' . implode('/', $path),
                'host' => ['{{' . $this->variable('base_url') . '}}'],
                'path' => $path,
            ],
        ];
        if ($query) {
            $request['url']['query'] = array_map(fn($k, $v) => ['key' => $k, 'value' => $v, 'disabled' => true], array_keys($query), $query);
            $request['url']['raw'] .= '?' . http_build_query($query);
        }
        if ($body !== null) {
            $request['header'][] = ['key' => 'Content-Type', 'value' => $format === 'jsonapi' ? JsonApiRequestHelper::MEDIA_TYPE : 'application/json'];
            $rawBody = $body ? json_encode($body, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : '{}';
            foreach ($unquotedVariables as $variable) {
                $quoted = json_encode('{{' . $variable . '}}');
                $rawBody = str_replace($quoted, '{{' . $variable . '}}', $rawBody);
            }
            $request['body'] = [
                'mode' => 'raw',
                'raw' => $rawBody,
                'options' => ['raw' => ['language' => 'json']],
            ];
        }
        return $request;
    }

    private function authItem(array $endpoint, array $authExample = [], string $tokenKey = 'token'): array
    {
        $name = $endpoint['name'];
        $request = $this->request($endpoint, $name == 'login'
            ? [backpack_authentication_column() => '{{' . $this->variable('username') . '}}', 'password' => '{{' . $this->variable('password') . '}}', 'device_name' => 'postman']
            : null);
        // auth endpoints answer plain JSON, not JSON:API
        $request['header'] = [['key' => 'Accept', 'value' => 'application/json']];
        if (isset($request['body'])) {
            $request['header'][] = ['key' => 'Content-Type', 'value' => 'application/json'];
        }
        if ($name == 'login') {
            $request['auth'] = ['type' => 'noauth'];
        }
        $token = $this->variable('token');
        $script = $name == 'logout'
            ? "pm.environment.unset('$token');"
            : "if (pm.response.code === 200) {\n    pm.environment.set('$token', pm.response.json()[" . json_encode($tokenKey) . "]);\n}";
        $item = [
            'name' => ucfirst($name),
            'event' => [['listen' => 'test', 'script' => ['type' => 'text/javascript', 'exec' => explode("\n", $script)]]],
            'request' => $request,
        ];
        if ($name != 'logout') {
            $body = ($authExample + [
                $tokenKey => '1|aBcDeFgHiJkLmNoPqRsTuVwXyZ',
                'token_type' => 'Bearer',
                'expires_at' => '2030-01-01T00:00:00+00:00',
            ]);
            $item['response'] = [[
                'name' => 'Success',
                'originalRequest' => $request,
                'status' => 'OK',
                'code' => 200,
                '_postman_previewlanguage' => 'json',
                'header' => [['key' => 'Content-Type', 'value' => 'application/json']],
                'body' => json_encode($body, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ]];
        }

        return $item;
    }

    private function crudItem(array $endpoint, string $basename, array $resource): array
    {
        $operation = $endpoint['operation'];
        $resourceType = $endpoint['type'] ?? $basename;
        $format = $endpoint['request_format'] ?? 'json';
        $body = null;
        $query = [];
        $unquotedVariables = [];
        if (in_array($operation, ['create', 'update']) && in_array($endpoint['method'], ['POST', 'PUT', 'PATCH'])) {
            $fields = $resource[$operation] ?? [];
            if ($format === 'jsonapi') {
                $data = ['type' => $resourceType];
                if ($operation == 'update') {
                    $data['id'] = '{{' . $basename . '}}';
                }
                $data += $this->fieldsPayload($fields, $basename, $operation === 'create');
                $body = ['data' => $data];
            } else {
                $body = $this->plainPayload($fields, $basename, $operation === 'create');
            }
            foreach ($fields as $field) {
                if ($field['kind'] == 'attribute' && ($field['schema']['type'] ?? 'string') !== 'string') {
                    $unquotedVariables[] = $basename . '_' . $field['name'];
                }
            }
        } elseif (isset($endpoint['fields']) && in_array($endpoint['method'], ApiSpecBuilder::BODY_METHODS)) {
            $body = $format === 'jsonapi'
                ? ['data' => ['type' => $endpoint['request_type'] ?? $resourceType] + $this->fieldsPayload($endpoint['fields'])]
                : $this->plainPayload($endpoint['fields']);
        } elseif (isset($endpoint['fields'])) {
            foreach ($endpoint['fields'] as $field) {
                $query[$field['name']] = (string)ApiSpecBuilder::exampleValue($field['schema']);
            }
        } elseif ($endpoint['method'] == 'POST') {
            $body = [];
        }
        if ($operation == 'list' && $endpoint['method'] == 'GET') {
            $query = ['page[number]' => '1', 'page[size]' => '25', 'sort' => '-id', 'filter[column][contains]' => ''];
        }
        if (!empty($endpoint['relationships']) && $endpoint['method'] == 'GET') {
            $query['include'] = implode(',', array_keys($endpoint['relationships']));
        }
        $item = [
            'name' => $endpoint['name'] . ' (' . $endpoint['method'] . ')',
            'request' => $this->request($endpoint, $body, $query, $unquotedVariables, $format),
        ];
        if ($operation == 'create' && $endpoint['method'] == 'POST') {
            $variable = json_encode($basename, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $item['event'] = [[
                'listen' => 'test',
                'script' => [
                    'type' => 'text/javascript',
                    'exec' => [
                        'if (pm.response.code === 201) {',
                        '    const data = pm.response.json().data;',
                        '    if (data && data.id !== undefined) {',
                        "        pm.collectionVariables.set($variable, data.id);",
                        '    }',
                        '}',
                    ],
                ],
            ]];
        }
        return $item;
    }

    /**
     * The body of a request in the plain json format: the fields as straight key value pairs, a to-one relationship
     * as "<relation>_id" (the same as the rules name it)
     *
     * @param array<string, array> $fields
     */
    private function plainPayload(array $fields, ?string $variablePrefix = null, bool $relationshipVariables = false): array
    {
        $payload = [];
        foreach ($fields as $field) {
            if ($field['kind'] == 'to-one') {
                $payload[$field['relation'] . '_id'] = $relationshipVariables ? '{{' . $field['relation'] . '}}' : '';
            } else {
                $payload[$field['name']] = $variablePrefix === null
                    ? ApiSpecBuilder::exampleValue($field['schema'])
                    : '{{' . $variablePrefix . '_' . $field['name'] . '}}';
            }
        }
        return $payload;
    }

    /** @param array<string, array> $fields */
    private function fieldsPayload(array $fields, ?string $variablePrefix = null, bool $relationshipVariables = false): array
    {
        $attributes = [];
        $relationships = [];
        foreach ($fields as $field) {
            if ($field['kind'] == 'to-one') {
                $relationships[$field['relation']] = [
                    'data' => [
                        'type' => $field['resource_type'] ?? $field['relation'],
                        'id' => $relationshipVariables ? '{{' . $field['relation'] . '}}' : '',
                    ],
                ];
            } else {
                $attributes[$field['name']] = $variablePrefix === null
                    ? ApiSpecBuilder::exampleValue($field['schema'])
                    : '{{' . $variablePrefix . '_' . $field['name'] . '}}';
            }
        }
        $payload = ['attributes' => (object)$attributes];
        if ($relationships) {
            $payload['relationships'] = $relationships;
        }
        return $payload;
    }
}
