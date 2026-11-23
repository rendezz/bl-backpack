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
        if (!empty($spec['oauth'])) {
            $items[] = $this->oauthFolder($spec['oauth']);
            $items[] = $this->mcpFolder($spec['oauth']);
        }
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
        $info = [
            'name' => $name,
            'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
        ];
        if (!empty($spec['global_documentation'])) {
            $info['description'] = $spec['global_documentation'];
        }
        return [
            'info' => $info,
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

    public function environment(string $name, string $baseUrl, bool $oauth = false): array
    {
        $values = [
            ['key' => $this->variable('base_url'), 'value' => $baseUrl, 'type' => 'default', 'enabled' => true],
            ['key' => $this->variable('username'), 'value' => '', 'type' => 'default', 'enabled' => true],
            ['key' => $this->variable('password'), 'value' => '', 'type' => 'secret', 'enabled' => true],
            ['key' => $this->variable('token'), 'value' => '', 'type' => 'secret', 'enabled' => true],
        ];
        if ($oauth) {
            foreach ([
                         'oauth_client_id' => ['', 'default'],
                         'oauth_client_secret' => ['', 'secret'],
                         'oauth_redirect_uri' => [self::OAUTH_REDIRECT_URI, 'default'],
                         'oauth_code_verifier' => ['', 'secret'],
                         'oauth_code_challenge' => ['', 'default'],
                         'oauth_code' => ['', 'secret'],
                         'oauth_refresh_token' => ['', 'secret'],
                     ] as $key => [$value, $type]) {
                $values[] = ['key' => $this->variable($key), 'value' => $value, 'type' => $type, 'enabled' => true];
            }
        }

        return [
            'name' => $name,
            'values' => $values,
            '_postman_variable_scope' => 'environment',
        ];
    }

    /** The redirect URI of Postman's browser based OAuth callback, add it to bl-backpack.api.oauth.allowed_redirect_uris */
    private const OAUTH_REDIRECT_URI = 'https://oauth.pstmn.io/v1/callback';

    private function oauthFolder(array $oauth): array
    {
        $v = fn(string $name) => '{{' . $this->variable($name) . '}}';
        $token = $this->variable('token');
        $refresh = $this->variable('oauth_refresh_token');
        $storeTokens = "if (pm.response.code === 200) {\n    const json = pm.response.json();\n    pm.environment.set('$token', json.access_token);\n"
            . "    if (json.refresh_token) {\n        pm.environment.set('$refresh', json.refresh_token);\n    }\n}";
        $scope = implode(' ', array_keys($oauth['scopes']));
        $endpoints = $oauth['endpoints'];
        $items = [];
        $add = function (string $key, string $name, array $options = []) use (&$items, $endpoints) {
            if (isset($endpoints[$key])) {
                $items[] = $this->oauthItem($name, $endpoints[$key], $options);
            }
        };

        $add('resource_metadata', 'Protected resource metadata', ['noauth' => true]);
        $add('server_metadata', 'Authorization server metadata', ['noauth' => true]);
        $add('register', 'Register client', [
            'noauth' => true,
            'json' => ['client_name' => 'Postman', 'redirect_uris' => [$v('oauth_redirect_uri')]],
            'script' => "if (pm.response.code === 201) {\n    pm.environment.set('" . $this->variable('oauth_client_id') . "', pm.response.json().client_id);\n}",
            'description' => 'Dynamic client registration. The redirect URI must be in `bl-backpack.api.oauth.allowed_redirect_uris`. Stores the client id in the environment.',
        ]);
        $add('authorize', 'Authorize (open in a browser)', [
            'noauth' => true,
            'query' => [
                'response_type' => 'code',
                'client_id' => $v('oauth_client_id'),
                'redirect_uri' => $v('oauth_redirect_uri'),
                'code_challenge' => $v('oauth_code_challenge'),
                'code_challenge_method' => 'S256',
                'scope' => $scope,
                'state' => 'postman',
            ],
            'prerequest' => "const verifier = CryptoJS.lib.WordArray.random(32).toString(CryptoJS.enc.Hex);\n"
                . "const challenge = CryptoJS.SHA256(verifier).toString(CryptoJS.enc.Base64).replace(/\\+/g, '-').replace(/\\//g, '_').replace(/=+$/, '');\n"
                . "pm.environment.set('" . $this->variable('oauth_code_verifier') . "', verifier);\n"
                . "pm.environment.set('" . $this->variable('oauth_code_challenge') . "', challenge);",
            'description' => "Generates a PKCE verifier and challenge. Copy the URL of this request into a browser, log in and authorize, then copy the `code` query parameter of the redirect into `" . $this->variable('oauth_code') . "` and send the next request. The code is single use and short lived.",
        ]);
        $add('token', 'Token: authorization code', [
            'noauth' => true,
            'form' => ['grant_type' => 'authorization_code', 'client_id' => $v('oauth_client_id'), 'code' => $v('oauth_code'), 'redirect_uri' => $v('oauth_redirect_uri'), 'code_verifier' => $v('oauth_code_verifier')],
            'script' => $storeTokens,
            'description' => 'Exchanges the code for tokens and stores them in the environment; every other request then uses the access token.',
        ]);
        $add('token', 'Token: refresh', [
            'noauth' => true,
            'form' => ['grant_type' => 'refresh_token', 'client_id' => $v('oauth_client_id'), 'refresh_token' => $v('oauth_refresh_token')],
            'script' => $storeTokens,
            'description' => 'A refresh token works once; the response contains the replacement.',
        ]);
        $add('token', 'Token: client credentials', [
            'noauth' => true,
            'form' => ['grant_type' => 'client_credentials', 'client_id' => $v('oauth_client_id'), 'client_secret' => $v('oauth_client_secret'), 'scope' => $scope],
            'script' => $storeTokens,
            'description' => 'Only for confidential clients created with `php artisan bl-backpack:oauth_client --user=<id>`.',
        ]);

        $add('userinfo', 'Userinfo', [
            'description' => 'Returns the user behind the access token (`sub` plus the registered auth attributes). Uses the access token from this folder.',
        ]);

        return ['name' => 'OAuth', 'description' => 'OAuth 2.1 flow. Tokens are stored in `' . $token . '`.', 'item' => $items];
    }

    private function mcpFolder(array $oauth): array
    {
        $items = [];
        if (isset($oauth['endpoints']['mcp'])) {
            $items[] = $this->oauthItem('MCP: initialize', $oauth['endpoints']['mcp'], ['json' => ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-06-18', 'capabilities' => new \stdClass(), 'clientInfo' => ['name' => 'postman', 'version' => '1']]]]);
            $items[] = $this->oauthItem('MCP: list tools', $oauth['endpoints']['mcp'], ['json' => ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list']]);
        }

        return ['name' => 'AI Integration', 'description' => 'The MCP endpoint for AI clients such as claude.ai. Uses the access token from the OAuth folder.', 'item' => $items];
    }

    /** @param array{noauth?: bool, json?: array, form?: array, query?: array, script?: string, prerequest?: string, description?: string} $options */
    private function oauthItem(string $name, array $endpoint, array $options): array
    {
        $base = '{{' . $this->variable('base_url') . '}}';
        $path = explode('/', $endpoint['uri']);
        $query = $options['query'] ?? [];
        $url = ['raw' => $base . '/' . $endpoint['uri'], 'host' => [$base], 'path' => $path];
        if ($query) {
            $url['query'] = array_map(fn($k, $v) => ['key' => $k, 'value' => $v], array_keys($query), $query);
            $url['raw'] .= '?' . urldecode(http_build_query($query));
        }
        $request = ['method' => $endpoint['method'], 'header' => [['key' => 'Accept', 'value' => 'application/json']], 'url' => $url];
        if (isset($options['json'])) {
            $request['header'][] = ['key' => 'Content-Type', 'value' => 'application/json'];
            $request['body'] = ['mode' => 'raw', 'raw' => json_encode($options['json'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), 'options' => ['raw' => ['language' => 'json']]];
        }
        if (isset($options['form'])) {
            $request['body'] = ['mode' => 'urlencoded', 'urlencoded' => array_map(fn($k, $v) => ['key' => $k, 'value' => $v, 'type' => 'text'], array_keys($options['form']), $options['form'])];
        }
        if (!empty($options['noauth'])) {
            $request['auth'] = ['type' => 'noauth'];
        }
        if (!empty($options['description'])) {
            $request['description'] = $options['description'];
        }
        $item = ['name' => $name, 'request' => $request];
        $events = [];
        foreach (['prerequest' => 'prerequest', 'script' => 'test'] as $option => $listen) {
            if (!empty($options[$option])) {
                $events[] = ['listen' => $listen, 'script' => ['type' => 'text/javascript', 'exec' => explode("\n", $options[$option])]];
            }
        }
        if ($events) {
            $item['event'] = $events;
        }

        return $item;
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
        $script = match ($name) {
            'logout' => "pm.environment.unset('$token');",
            'userinfo' => null,
            default => "if (pm.response.code === 200) {\n    pm.environment.set('$token', pm.response.json()[" . json_encode($tokenKey) . "]);\n}",
        };
        $item = [
            'name' => ucfirst($name),
            'request' => $request,
        ];
        if ($script !== null) {
            $item['event'] = [['listen' => 'test', 'script' => ['type' => 'text/javascript', 'exec' => explode("\n", $script)]]];
        }
        if ($name != 'logout') {
            $body = $name == 'userinfo'
                ? ['sub' => '1'] + $authExample
                : ($authExample + [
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
        if ($operation == 'list' && in_array($endpoint['method'], ['GET', 'POST'])) {
            $query = ['page[number]' => '1', 'page[size]' => '25', 'sort' => '-id', 'filter[column][contains]' => '', 'filter[search]' => ''];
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
