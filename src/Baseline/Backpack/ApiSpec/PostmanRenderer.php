<?php

namespace Baseline\Backpack\ApiSpec;

use Baseline\Backpack\JsonApi\JsonApiRequest;
use Illuminate\Support\Str;

/** Turns the description of ApiSpecBuilder into a Postman v2.1 collection and environment */
class PostmanRenderer
{
    public const BASE_URL = '{{bl_backpack_base_url}}';
    public const TOKEN = 'bl_backpack_token';

    public function collection(array $spec, string $name): array
    {
        $authFolder = [
            'name' => 'Auth',
            'item' => array_map(fn($e) => $this->withDocs($this->authItem($e), $e), $spec['auth']),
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
            'auth' => ['type' => 'bearer', 'bearer' => [['key' => 'token', 'value' => '{{' . self::TOKEN . '}}', 'type' => 'string']]],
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
                ['key' => 'bl_backpack_base_url', 'value' => $baseUrl, 'type' => 'default', 'enabled' => true],
                ['key' => 'bl_backpack_username', 'value' => '', 'type' => 'default', 'enabled' => true],
                ['key' => 'bl_backpack_password', 'value' => '', 'type' => 'secret', 'enabled' => true],
                ['key' => self::TOKEN, 'value' => '', 'type' => 'secret', 'enabled' => true],
            ],
            '_postman_variable_scope' => 'environment',
        ];
    }

    private function request(array $endpoint, ?array $body = null, array $query = [], array $unquotedVariables = []): array
    {
        $path = array_map(function ($segment) {
            if (preg_match('/^\{(\w+)\}$/', $segment, $m)) {
                return '{{' . $m[1] . '}}';
            }
            return $segment;
        }, explode('/', $endpoint['uri']));
        $request = [
            'method' => $endpoint['method'],
            'header' => [['key' => 'Accept', 'value' => JsonApiRequest::MEDIA_TYPE]],
            'url' => [
                'raw' => self::BASE_URL . '/' . implode('/', $path),
                'host' => [self::BASE_URL],
                'path' => $path,
            ],
        ];
        if ($query) {
            $request['url']['query'] = array_map(fn($k, $v) => ['key' => $k, 'value' => $v, 'disabled' => true], array_keys($query), $query);
            $request['url']['raw'] .= '?' . http_build_query($query);
        }
        if ($body !== null) {
            $request['header'][] = ['key' => 'Content-Type', 'value' => JsonApiRequest::MEDIA_TYPE];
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

    private function authItem(array $endpoint): array
    {
        $name = $endpoint['name'];
        $request = $this->request($endpoint, $name == 'login'
            ? [backpack_authentication_column() => '{{bl_backpack_username}}', 'password' => '{{bl_backpack_password}}', 'device_name' => 'postman']
            : null);
        // auth endpoints answer plain JSON, not JSON:API
        $request['header'] = [['key' => 'Accept', 'value' => 'application/json']];
        if (isset($request['body'])) {
            $request['header'][] = ['key' => 'Content-Type', 'value' => 'application/json'];
        }
        if ($name == 'login') {
            $request['auth'] = ['type' => 'noauth'];
        }
        $script = $name == 'logout'
            ? "pm.environment.unset('" . self::TOKEN . "');"
            : "if (pm.response.code === 200) {\n    pm.environment.set('" . self::TOKEN . "', pm.response.json().token);\n}";
        return [
            'name' => ucfirst($name),
            'event' => [['listen' => 'test', 'script' => ['type' => 'text/javascript', 'exec' => explode("\n", $script)]]],
            'request' => $request,
        ];
    }

    private function crudItem(array $endpoint, string $basename, array $resource): array
    {
        $operation = $endpoint['operation'];
        $body = null;
        $query = [];
        $unquotedVariables = [];
        if (in_array($operation, ['create', 'update']) && in_array($endpoint['method'], ['POST', 'PUT', 'PATCH'])) {
            $data = ['type' => $basename];
            if ($operation == 'update') {
                $data['id'] = '{{' . $basename . '}}';
            }
            $fields = $resource[$operation] ?? [];
            $data += $this->fieldsPayload($fields, $basename, $operation === 'create');
            foreach ($fields as $field) {
                if ($field['kind'] == 'attribute' && ($field['schema']['type'] ?? 'string') !== 'string') {
                    $unquotedVariables[] = $basename . '_' . $field['name'];
                }
            }
            $body = ['data' => $data];
        } elseif (isset($endpoint['fields']) && in_array($endpoint['method'], ApiSpecBuilder::BODY_METHODS)) {
            $body = ['data' => ['type' => $basename] + $this->fieldsPayload($endpoint['fields'])];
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
        $item = [
            'name' => $endpoint['name'] . ' (' . $endpoint['method'] . ')',
            'request' => $this->request($endpoint, $body, $query, $unquotedVariables),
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

    /** @param array<string, array> $fields */
    private function fieldsPayload(array $fields, ?string $variablePrefix = null, bool $relationshipVariables = false): array
    {
        $attributes = [];
        $relationships = [];
        foreach ($fields as $field) {
            if ($field['kind'] == 'to-one') {
                $relationships[$field['relation']] = [
                    'data' => [
                        'type' => $field['relation'],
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
