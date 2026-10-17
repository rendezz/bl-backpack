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
        $items = [['name' => 'Auth', 'item' => array_map(fn($e) => $this->authItem($e), $spec['auth'])]];
        foreach ($spec['resources'] as $basename => $resource) {
            $items[] = [
                'name' => Str::headline($basename),
                'item' => array_map(fn($e) => $this->crudItem($e, $basename, $resource), $resource['endpoints']),
            ];
        }
        return [
            'info' => [
                'name' => $name,
                'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
            ],
            'auth' => ['type' => 'bearer', 'bearer' => [['key' => 'token', 'value' => '{{' . self::TOKEN . '}}', 'type' => 'string']]],
            'item' => $items,
        ];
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

    private function request(array $endpoint, ?array $body = null, array $query = []): array
    {
        $variables = [];
        $path = array_map(function ($segment) use (&$variables) {
            if (preg_match('/^\{(\w+)\}$/', $segment, $m)) {
                $variables[] = ['key' => $m[1], 'value' => ''];
                return ':' . $m[1];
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
                'variable' => $variables,
            ],
        ];
        if ($query) {
            $request['url']['query'] = array_map(fn($k, $v) => ['key' => $k, 'value' => $v, 'disabled' => true], array_keys($query), $query);
            $request['url']['raw'] .= '?' . http_build_query($query);
        }
        if ($body !== null) {
            $request['header'][] = ['key' => 'Content-Type', 'value' => JsonApiRequest::MEDIA_TYPE];
            $request['body'] = [
                'mode' => 'raw',
                'raw' => $body ? json_encode($body, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : '{}',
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
        if (in_array($operation, ['create', 'update']) && in_array($endpoint['method'], ['POST', 'PUT', 'PATCH'])) {
            $data = ['type' => $basename];
            if ($operation == 'update') {
                $data['id'] = '';
            }
            $data += $this->fieldsPayload($resource[$operation] ?? []);
            $body = ['data' => $data];
        } elseif ($endpoint['method'] == 'POST') {
            $body = [];
        }
        if ($operation == 'list' && $endpoint['method'] == 'GET') {
            $query = ['page[number]' => '1', 'page[size]' => '25', 'sort' => '-id', 'filter[column]' => ''];
        }
        return ['name' => $endpoint['name'] . ' (' . $endpoint['method'] . ')', 'request' => $this->request($endpoint, $body, $query)];
    }

    /** @param array<string, array> $fields */
    private function fieldsPayload(array $fields): array
    {
        $attributes = [];
        $relationships = [];
        foreach ($fields as $field) {
            if ($field['kind'] == 'to-one') {
                $relationships[$field['relation']] = ['data' => ['type' => $field['relation'], 'id' => '']];
            } else {
                $attributes[$field['name']] = ApiSpecBuilder::exampleValue($field['schema']);
            }
        }
        $payload = ['attributes' => (object)$attributes];
        if ($relationships) {
            $payload['relationships'] = $relationships;
        }
        return $payload;
    }
}
