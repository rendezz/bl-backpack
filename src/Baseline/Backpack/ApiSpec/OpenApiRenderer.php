<?php

namespace Baseline\Backpack\ApiSpec;

use Baseline\Backpack\Helpers\JsonApi\JsonApiRequestHelper;
use Illuminate\Support\Str;

/** Turns the description of ApiSpecBuilder into an OpenAPI 3.0 document */
class OpenApiRenderer
{
    private const JSON_API = JsonApiRequestHelper::MEDIA_TYPE;

    public function render(array $spec, string $title, string $baseUrl, string $version): array
    {
        $schemas = $this->commonSchemas();
        $paths = [];
        $tags = [];

        $authTag = ['name' => 'Auth'];
        if (!empty($spec['auth_documentation'])) {
            $authTag['description'] = $spec['auth_documentation'];
        }
        $tags[] = $authTag;
        foreach ($spec['auth'] as $endpoint) {
            $paths['/' . $endpoint['uri']][strtolower($endpoint['method'])] = $this->authOperation($endpoint, $spec['auth_example'] ?? [], $spec['token_key'] ?? 'token') + $this->externalDocs($endpoint['docs'] ?? null);
        }
        if (!empty($spec['oauth'])) {
            $tags[] = ['name' => 'OAuth', 'description' => 'OAuth 2.1 authorization server (authorization code with PKCE S256, refresh tokens, client credentials). Tokens issued here are used as bearer tokens on every other endpoint.'];
            if (isset($spec['oauth']['endpoints']['mcp'])) {
                $tags[] = ['name' => 'AI Integration', 'description' => 'The MCP endpoint (JSON-RPC over HTTP) for AI clients such as claude.ai. Every JSON:API route is exposed as a tool. Authenticate with an OAuth access token.'];
            }
            foreach ($this->oauthOperations($spec['oauth'], $spec['auth_example'] ?? []) as $endpoint => $operation) {
                $paths['/' . $spec['oauth']['endpoints'][$endpoint]['uri']][strtolower($spec['oauth']['endpoints'][$endpoint]['method'])] = $operation;
            }
            $schemas += $this->oauthSchemas();
        }
        foreach ($spec['resources'] as $basename => $resource) {
            $label = Str::headline($basename);
            $tag = ['name' => $label] + $this->externalDocs($resource['docs'] ?? null);
            if (!empty($resource['documentation'])) {
                $tag['description'] = $resource['documentation'];
            }
            $tags[] = $tag;
            $schemas += $this->resourceSchemas($basename, $label, $resource);
            foreach ($resource['endpoints'] as $endpoint) {
                $operation = $this->crudOperation($endpoint, $basename, $label, $resource) + $this->externalDocs($endpoint['docs'] ?? null);
                if (!empty($endpoint['documentation'])) {
                    $operation['description'] = $endpoint['documentation'];
                }
                $paths['/' . $endpoint['uri']][strtolower($endpoint['method'])] = $operation;
            }
        }

        return [
            'openapi' => '3.0.3',
            'info' => [
                'title' => $title,
                'version' => $version,
                'description' => implode("\n\n", array_filter([
                    $spec['global_documentation'] ?? null,
                    'JSON:API over the bl-backpack CRUD routes. Send `Accept: ' . self::JSON_API . '` (and the same `Content-Type` for bodies). '
                    . 'Authenticate with a bearer token from `POST /' . ($spec['auth'][0]['uri'] ?? 'auth/login') . '`.',
                ])),
            ],
            'servers' => [['url' => $baseUrl]],
            'tags' => $tags,
            'paths' => $paths ?: (object)[],
            'components' => [
                'securitySchemes' => $this->securitySchemes(),
                'schemas' => $schemas,
                'responses' => $this->commonResponses(),
            ],
            'security' => array_map(fn($name) => [$name => []], array_keys($this->securitySchemes())),
        ];
    }

    private function securitySchemes(): array
    {
        $schemes = ['bearerAuth' => ['type' => 'http', 'scheme' => 'bearer']];
        if (config('bl-backpack.api.oauth.enabled')) {
            $path = trim(config('bl-backpack.api.oauth.path', 'oauth'), '/');
            $schemes['oauth2'] = ['type' => 'oauth2', 'flows' => ['authorizationCode' => [
                'authorizationUrl' => url($path . '/authorize'),
                'tokenUrl' => url($path . '/token'),
                'scopes' => (object)config('bl-backpack.api.oauth.scopes', []),
            ]]];
        }

        return $schemes;
    }

    private function externalDocs(?string $url): array
    {
        return $url ? ['externalDocs' => ['description' => 'Documentation', 'url' => $url]] : [];
    }

    private function commonSchemas(): array
    {
        return [
            'JsonApiError' => [
                'type' => 'object',
                'properties' => [
                    'errors' => ['type' => 'array', 'items' => [
                        'type' => 'object',
                        'properties' => [
                            'status' => ['type' => 'string'],
                            'title' => ['type' => 'string'],
                            'detail' => ['type' => 'string'],
                            'source' => ['type' => 'object', 'properties' => ['pointer' => ['type' => 'string']]],
                        ],
                    ]],
                ],
            ],
            'JsonApiLinks' => [
                'type' => 'object',
                'properties' => [
                    'self' => ['type' => 'string'],
                    'first' => ['type' => 'string'],
                    'prev' => ['type' => 'string', 'nullable' => true],
                    'next' => ['type' => 'string', 'nullable' => true],
                    'last' => ['type' => 'string'],
                ],
            ],
        ];
    }

    private function commonResponses(): array
    {
        $error = fn(string $description) => [
            'description' => $description,
            'content' => [self::JSON_API => ['schema' => ['$ref' => '#/components/schemas/JsonApiError']]],
        ];
        return [
            'BadRequest' => $error('The request is invalid'),
            'Unauthorized' => $error('Missing or invalid token'),
            'Forbidden' => $error('Not allowed, or the resource is not available through the API'),
            'NotFound' => $error('The resource does not exist'),
            'Conflict' => $error('The resource type or id does not match, or a veto refused the change'),
            'Unprocessable' => $error('Validation failed, `source.pointer` points at the field, or `source.parameter` names a query parameter'),
        ];
    }

    private function ref(string $response): array
    {
        return ['$ref' => '#/components/responses/' . $response];
    }

    private function pageMetaProperties(): array
    {
        $integer = ['type' => 'integer'];
        return [
            'total' => $integer,
            'current_page' => $integer,
            'per_page' => $integer,
            'last_page' => $integer,
            'from' => $integer + ['nullable' => true],
            'to' => $integer + ['nullable' => true],
        ];
    }

    private function resourceSchemas(string $basename, string $label, array $resource): array
    {
        $name = Str::studly($basename);
        $types = ($resource['types'] ?? []) ?: [$basename];
        $schemas = $this->resourceSchemaPair($name, $types, $resource['attributes'] ?: [], $resource['relationships'] ?? []);
        foreach ($resource['endpoints'] as $endpoint) {
            $key = $this->operationSchemaKey($name, $endpoint, $resource);
            if ($key !== "{$name}Resource") {
                $schemas += $this->resourceSchemaPair(substr($key, 0, -8), [$endpoint['type'] ?? $types[0]], $endpoint['attributes'], $endpoint['relationships'] ?? []);
            }
        }
        foreach (['create' => 'Create', 'update' => 'Update'] as $operation => $suffix) {
            if ($resource[$operation] !== null || $this->hasOperation($resource, $operation)) {
                $schemas["{$name}{$suffix}Request"] = $this->requestSchema($this->operationType($resource, $operation, $types[0]), $resource[$operation], $operation == 'update', $resource['request_formats'][$operation] ?? 'json');
            }
        }
        return $schemas;
    }

    /** The type an operation exposes, the first of the resource's types when it has no endpoint for it */
    private function operationType(array $resource, string $operation, string $fallback): string
    {
        foreach ($resource['endpoints'] as $endpoint) {
            if ($endpoint['operation'] == $operation) {
                return $endpoint['type'] ?? $fallback;
            }
        }
        return $fallback;
    }

    /** The Attributes and Resource schemas under a prefix */
    private function resourceSchemaPair(string $prefix, array $types, array $attributes, array $relationships = []): array
    {
        $properties = [
            'type' => ['type' => 'string', 'enum' => array_values(array_unique($types))],
            'id' => ['type' => 'string'],
            'attributes' => ['$ref' => "#/components/schemas/{$prefix}Attributes"],
        ];
        if ($relationships) {
            $properties['relationships'] = ['type' => 'object', 'properties' => array_map(function ($relationship) {
                $identifier = ['type' => 'object', 'properties' => [
                    'type' => ['type' => 'string', 'enum' => $relationship['types'] ?? [$relationship['type']]],
                    'id' => ['type' => 'string'],
                ]];
                return ['type' => 'object', 'properties' => ['data' => $relationship['many']
                    ? ['type' => 'array', 'items' => $identifier]
                    : $identifier + ['nullable' => true]]];
            }, $relationships)];
        }
        $properties['links'] = ['type' => 'object', 'properties' => ['self' => ['type' => 'string']]];
        return [
            "{$prefix}Attributes" => [
                'type' => 'object',
                'properties' => $attributes ? array_map(fn($s) => $s ?: (object)[], $attributes) : (object)[],
            ],
            "{$prefix}Resource" => [
                'type' => 'object',
                'required' => ['type', 'id'],
                'properties' => $properties,
            ],
        ];
    }

    /** The resource schema an endpoint returns: its own when its operation exposes something other than the resource's union */
    private function operationSchemaKey(string $name, array $endpoint, array $resource): string
    {
        $attributes = $endpoint['attributes'] ?? null;
        if ($attributes === null
            || ($attributes == ($resource['attributes'] ?: []) && ($endpoint['relationships'] ?? []) == ($resource['relationships'] ?? []))) {
            return "{$name}Resource";
        }
        return $name . Str::studly($endpoint['operation']) . 'Resource';
    }

    private function hasOperation(array $resource, string $operation): bool
    {
        return (bool)array_filter($resource['endpoints'], fn($e) => $e['operation'] == $operation);
    }

    /** The media type of a request body, by the request format of its operation */
    private function bodyMediaType(string $format): string
    {
        return $format === 'jsonapi' ? self::JSON_API : 'application/json';
    }

    /** The body schema of a request in the plain json format: straight key value pairs, a to-one as "<relation>_id" */
    private function plainRequestSchema(?array $fields, bool $updating): array
    {
        $properties = [];
        $required = [];
        foreach ($fields ?? [] as $field) {
            if ($field['kind'] == 'to-one') {
                $name = $field['relation'] . '_id';
                $properties[$name] = ['type' => 'string', 'nullable' => true];
            } else {
                $name = $field['name'];
                $properties[$name] = $field['schema'];
            }
            if ($field['required'] && !$updating) {
                $required[] = $name;
            }
        }
        $schema = ['type' => 'object', 'properties' => $properties ?: (object)[]];
        if ($required) {
            $schema['required'] = $required;
        }
        return $schema;
    }

    private function requestSchema(string $resourceType, ?array $fields, bool $updating, string $format = 'jsonapi'): array
    {
        if ($format !== 'jsonapi') {
            return $this->plainRequestSchema($fields, $updating);
        }
        $attributes = [];
        $relationships = [];
        $required = [];
        foreach ($fields ?? [] as $field) {
            if ($field['kind'] == 'to-one') {
                $relationships[$field['relation']] = [
                    'type' => 'object',
                    'properties' => ['data' => [
                        'type' => 'object',
                        'nullable' => true,
                        'properties' => ['type' => ['type' => 'string', 'enum' => [$field['resource_type'] ?? $field['relation']]], 'id' => ['type' => 'string']],
                    ]],
                ];
            } else {
                $attributes[$field['name']] = $field['schema'];
            }
            if ($field['required'] && !$updating) {
                $required[$field['kind'] == 'to-one' ? 'relationships' : 'attributes'][] = $field['kind'] == 'to-one' ? $field['relation'] : $field['name'];
            }
        }
        $attributesSchema = ['type' => 'object', 'properties' => $attributes ?: (object)[]];
        if (!empty($required['attributes'])) {
            $attributesSchema['required'] = $required['attributes'];
        }
        $data = [
            'type' => 'object',
            'required' => $updating ? ['type', 'id'] : ['type'],
            'properties' => ['type' => ['type' => 'string', 'enum' => [$resourceType]]],
        ];
        if ($updating) {
            $data['properties']['id'] = ['type' => 'string'];
        }
        $data['properties']['attributes'] = $attributesSchema;
        if ($relationships) {
            $relationshipsSchema = ['type' => 'object', 'properties' => $relationships];
            if (!empty($required['relationships'])) {
                $relationshipsSchema['required'] = $required['relationships'];
            }
            $data['properties']['relationships'] = $relationshipsSchema;
        }
        return ['type' => 'object', 'required' => ['data'], 'properties' => ['data' => $data]];
    }

    private function pathParameters(array $endpoint): array
    {
        return array_map(fn($name) => [
            'name' => $name,
            'in' => 'path',
            'required' => true,
            'schema' => ['type' => 'string'],
        ], $endpoint['parameters']);
    }

    private function authOperation(array $endpoint, array $authExample = [], string $tokenKey = 'token'): array
    {
        $name = $endpoint['name'];
        $operation = [
            'tags' => ['Auth'],
            'operationId' => $endpoint['route'],
            'summary' => ucfirst($name),
            'parameters' => $this->pathParameters($endpoint),
        ];
        if ($name == 'login') {
            $column = backpack_authentication_column();
            $operation['security'] = [];
            $operation['requestBody'] = ['required' => true, 'content' => ['application/json' => ['schema' => [
                'type' => 'object',
                'required' => [$column, 'password'],
                'properties' => [
                    $column => ['type' => 'string'],
                    'password' => ['type' => 'string', 'format' => 'password'],
                    'device_name' => ['type' => 'string'],
                ],
            ]]]];
        }
        if ($name == 'userinfo') {
            $operation['responses'] = [
                '200' => ['description' => 'The user behind the bearer token', 'content' => ['application/json' => [
                    'schema' => ['type' => 'object', 'properties' => ['sub' => ['type' => 'string']] + array_map(fn($value) => $this->exampleSchema($value), $authExample)],
                    'example' => ['sub' => '1'] + $authExample,
                ]]],
                '401' => $this->ref('Unauthorized'),
            ];

            return $operation;
        }
        $operation['responses'] = $name == 'logout'
            ? ['200' => ['description' => 'The token was revoked'], '401' => $this->ref('Unauthorized')]
            : [
                '200' => ['description' => 'A bearer token', 'content' => ['application/json' => [
                    'schema' => $this->tokenSchema($authExample, $tokenKey),
                    'example' => $this->tokenExample($authExample, $tokenKey),
                ]]],
                '401' => $this->ref('Unauthorized'),
                '422' => $this->ref('Unprocessable'),
            ];
        return $operation;
    }

    /** @return array<string, array> the operation of each oauth endpoint by its key in $oauth['endpoints'] */
    private function oauthOperations(array $oauth, array $authExample): array
    {
        $json = fn(array $schema, $example = null) => ['application/json' => ['schema' => $schema] + ($example !== null ? ['example' => $example] : [])];
        $oauthError = ['description' => 'An OAuth error', 'content' => $json(['$ref' => '#/components/schemas/OAuthError'])];
        $operations = [];
        foreach ($oauth['endpoints'] as $key => $endpoint) {
            $operation = ['tags' => [$key === 'mcp' ? 'AI Integration' : 'OAuth'], 'operationId' => $endpoint['route'], 'security' => []];
            switch ($key) {
                case 'resource_metadata':
                    $operation += ['summary' => 'Protected resource metadata (RFC 9728)', 'responses' => ['200' => ['description' => 'Metadata', 'content' => $json(['type' => 'object', 'properties' => [
                        'resource' => ['type' => 'string'],
                        'authorization_servers' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'scopes_supported' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'bearer_methods_supported' => ['type' => 'array', 'items' => ['type' => 'string']],
                    ]])]]];
                    break;
                case 'server_metadata':
                    $operation += ['summary' => 'Authorization server metadata (RFC 8414)', 'responses' => ['200' => ['description' => 'Metadata', 'content' => $json(['type' => 'object', 'properties' => [
                        'issuer' => ['type' => 'string'],
                        'authorization_endpoint' => ['type' => 'string'],
                        'token_endpoint' => ['type' => 'string'],
                        'registration_endpoint' => ['type' => 'string'],
                        'response_types_supported' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'grant_types_supported' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'code_challenge_methods_supported' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'scopes_supported' => ['type' => 'array', 'items' => ['type' => 'string']],
                    ]])]]];
                    break;
                case 'register':
                    $operation += [
                        'summary' => 'Dynamic client registration (RFC 7591)',
                        'description' => 'Registers a public PKCE client. Redirect URIs must be in `bl-backpack.api.oauth.allowed_redirect_uris`.',
                        'requestBody' => ['required' => true, 'content' => $json(['type' => 'object', 'required' => ['redirect_uris'], 'properties' => [
                            'client_name' => ['type' => 'string'],
                            'redirect_uris' => ['type' => 'array', 'items' => ['type' => 'string']],
                        ]])],
                        'responses' => ['201' => ['description' => 'The registered client', 'content' => $json(['type' => 'object', 'properties' => [
                            'client_id' => ['type' => 'string'],
                            'client_name' => ['type' => 'string'],
                            'redirect_uris' => ['type' => 'array', 'items' => ['type' => 'string']],
                            'grant_types' => ['type' => 'array', 'items' => ['type' => 'string']],
                            'response_types' => ['type' => 'array', 'items' => ['type' => 'string']],
                            'token_endpoint_auth_method' => ['type' => 'string', 'example' => 'none'],
                        ]])], '400' => $oauthError],
                    ];
                    break;
                case 'authorize':
                    $query = fn(string $name, string $description, bool $required = true) => ['name' => $name, 'in' => 'query', 'required' => $required, 'description' => $description, 'schema' => ['type' => 'string']];
                    $operation += [
                        'summary' => 'Authorization request (open in a browser)',
                        'description' => 'Shows the login and consent page, then redirects to `redirect_uri` with `code` and `state` (or `error`). PKCE with `S256` is required.',
                        'parameters' => [
                            $query('response_type', 'Must be `code`'),
                            $query('client_id', 'The registered client id'),
                            $query('redirect_uri', 'A registered redirect URI'),
                            $query('code_challenge', 'base64url(SHA-256(code_verifier))'),
                            $query('code_challenge_method', 'Must be `S256`'),
                            $query('scope', 'Space separated scopes: ' . implode(', ', array_keys($oauth['scopes'])), false),
                            $query('state', 'Returned unchanged', false),
                        ],
                        'responses' => ['302' => ['description' => 'Redirect to the client with `code` or `error`'], '400' => ['description' => 'Invalid client or redirect URI']],
                    ];
                    break;
                case 'token':
                    $operation += [
                        'summary' => 'Token endpoint',
                        'description' => 'Grants: `authorization_code` (code, redirect_uri, code_verifier), `refresh_token` (rotated on use) and `client_credentials` (confidential clients only). Public clients send `client_id`; confidential clients also `client_secret` (body or HTTP Basic).',
                        'requestBody' => ['required' => true, 'content' => ['application/x-www-form-urlencoded' => ['schema' => ['type' => 'object', 'required' => ['grant_type'], 'properties' => [
                            'grant_type' => ['type' => 'string', 'enum' => ['authorization_code', 'refresh_token', 'client_credentials']],
                            'client_id' => ['type' => 'string'],
                            'client_secret' => ['type' => 'string', 'format' => 'password'],
                            'code' => ['type' => 'string'],
                            'redirect_uri' => ['type' => 'string'],
                            'code_verifier' => ['type' => 'string'],
                            'refresh_token' => ['type' => 'string'],
                            'scope' => ['type' => 'string'],
                        ]]]]],
                        'responses' => ['200' => ['description' => 'An access token', 'content' => $json(['$ref' => '#/components/schemas/OAuthToken'], [
                            'access_token' => '1|aBcDeFgHiJkLmNoPqRsTuVwXyZ', 'token_type' => 'Bearer', 'expires_in' => 3600, 'scope' => 'jsonapi', 'refresh_token' => 'aBcDeFgHiJkLmNoPqRsTuVwXyZ',
                        ])], '400' => $oauthError, '401' => $oauthError],
                    ];
                    break;
                case 'userinfo':
                    unset($operation['security']);
                    $operation += [
                        'summary' => 'Userinfo: the user behind the access token',
                        'description' => 'Returns `sub` (the user id) plus the attributes registered with `ApiAuthController::registerAuthAttributes()`.',
                        'responses' => [
                            '200' => ['description' => 'The user behind the access token', 'content' => $json(
                                ['type' => 'object', 'properties' => ['sub' => ['type' => 'string']] + array_map(fn($value) => $this->exampleSchema($value), $authExample)],
                                ['sub' => '1'] + $authExample,
                            )],
                            '401' => ['description' => 'Missing, invalid or expired token', 'content' => $json(['$ref' => '#/components/schemas/OAuthError'])],
                        ],
                    ];
                    break;
                case 'mcp':
                    unset($operation['security']);
                    $operation += [
                        'summary' => 'MCP endpoint (JSON-RPC over HTTP)',
                        'description' => 'Methods: `initialize`, `ping`, `tools/list`, `tools/call`. Every JSON:API route is a tool. Without a token the response is a 401 with a `WWW-Authenticate` header pointing at the protected resource metadata.',
                        'requestBody' => ['required' => true, 'content' => $json(['type' => 'object', 'required' => ['jsonrpc', 'method'], 'properties' => [
                            'jsonrpc' => ['type' => 'string', 'example' => '2.0'],
                            'id' => ['type' => 'integer'],
                            'method' => ['type' => 'string', 'example' => 'tools/list'],
                            'params' => ['type' => 'object'],
                        ]])],
                        'responses' => ['200' => ['description' => 'A JSON-RPC response', 'content' => $json(['type' => 'object'])], '401' => ['description' => 'Missing or invalid token']],
                    ];
                    break;
            }
            $operations[$key] = $operation;
        }

        return $operations;
    }

    private function oauthSchemas(): array
    {
        return [
            'OAuthError' => ['type' => 'object', 'properties' => ['error' => ['type' => 'string', 'example' => 'invalid_grant'], 'error_description' => ['type' => 'string']]],
            'OAuthToken' => ['type' => 'object', 'properties' => [
                'access_token' => ['type' => 'string'],
                'token_type' => ['type' => 'string', 'example' => 'Bearer'],
                'expires_in' => ['type' => 'integer'],
                'scope' => ['type' => 'string'],
                'refresh_token' => ['type' => 'string'],
            ]],
        ];
    }

    private function tokenSchema(array $authExample, string $tokenKey): array
    {
        $properties = array_map(fn($value) => $this->exampleSchema($value), $authExample);
        $properties += [
            $tokenKey => ['type' => 'string'],
            'token_type' => ['type' => 'string', 'example' => 'Bearer'],
            'expires_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
        ];

        return ['type' => 'object', 'properties' => $properties];
    }

    private function tokenExample(array $authExample, string $tokenKey): array
    {
        return $authExample + [
            $tokenKey => '1|aBcDeFgHiJkLmNoPqRsTuVwXyZ',
            'token_type' => 'Bearer',
            'expires_at' => '2030-01-01T00:00:00+00:00',
        ];
    }

    private function exampleSchema($value): array
    {
        if (is_array($value)) {
            if (array_is_list($value)) {
                return ['type' => 'array', 'items' => $value ? $this->exampleSchema($value[0]) : new \stdClass()];
            }

            return ['type' => 'object', 'properties' => array_map(fn($v) => $this->exampleSchema($v), $value)];
        }
        $type = match (true) {
            is_int($value) => 'integer',
            is_float($value) => 'number',
            is_bool($value) => 'boolean',
            default => 'string',
        };

        return $value === null ? ['nullable' => true] : ['type' => $type];
    }

    private function crudOperation(array $endpoint, string $basename, string $label, array $resource): array
    {
        $type = Str::studly($basename);
        $ref = ['$ref' => '#/components/schemas/' . $this->operationSchemaKey($type, $endpoint, $resource)];
        $many = $endpoint['many'] ?? $endpoint['operation'] === 'list';
        $relationships = $endpoint['relationships'] ?? [];
        $included = $relationships ? ['included' => ['type' => 'array', 'description' => 'The resources of the relationships asked for with include', 'items' => [
            'type' => 'object',
            'required' => ['type', 'id'],
            'properties' => ['type' => ['type' => 'string', 'enum' => array_values(array_unique(array_column($relationships, 'type')))], 'id' => ['type' => 'string'], 'attributes' => ['type' => 'object']],
        ]]] : [];
        $single = ['content' => [self::JSON_API => ['schema' => [
            'type' => 'object',
            'properties' => ['data' => $many ? ['type' => 'array', 'items' => $ref] : $ref] + $included,
        ]]]];
        $operationName = $endpoint['operation'];
        $operation = [
            'tags' => [$label],
            'operationId' => $endpoint['route'],
            'summary' => $this->summary($operationName, $endpoint['name'], $label),
            'parameters' => array_merge($this->pathParameters($endpoint), $this->includeParameters($relationships)),
            'responses' => [
                '401' => $this->ref('Unauthorized'),
                '403' => $this->ref('Forbidden'),
            ],
        ];
        switch ($operationName) {
            case 'list':
                $operation['parameters'] = array_merge($operation['parameters'], $this->listParameters($basename));
                $operation['responses']['200'] = $many
                    ? ['description' => 'A page of resources', 'content' => [self::JSON_API => ['schema' => [
                        'type' => 'object',
                        'properties' => [
                            'data' => ['type' => 'array', 'items' => $ref],
                            'meta' => ['type' => 'object', 'properties' => $this->pageMetaProperties()],
                            'links' => ['$ref' => '#/components/schemas/JsonApiLinks'],
                        ] + $included,
                    ]]]]
                    : ['description' => 'The resource'] + $single;
                $operation['responses']['400'] = $this->ref('BadRequest');
                break;
            case 'show':
                $operation['responses']['200'] = ['description' => 'The resource'] + $single;
                $operation['responses']['404'] = $this->ref('NotFound');
                break;
            case 'related':
                $item = ['type' => 'object', 'required' => ['type', 'id'], 'properties' => [
                    'type' => ['type' => 'string', 'enum' => $endpoint['types'] ?? [$endpoint['type']]],
                    'id' => ['type' => 'string'],
                    'attributes' => ['type' => 'object'],
                ]];
                $operation['responses']['200'] = ['description' => $many ? 'The related resources' : 'The related resource, or null'] + ['content' => [self::JSON_API => ['schema' => [
                    'type' => 'object',
                    'properties' => $many
                        ? ['data' => ['type' => 'array', 'items' => $item], 'meta' => ['type' => 'object', 'properties' => $this->pageMetaProperties()], 'links' => ['$ref' => '#/components/schemas/JsonApiLinks']]
                        : ['data' => $item + ['nullable' => true]],
                ]]]];
                $operation['responses']['404'] = $this->ref('NotFound');
                break;
            case 'create':
            case 'update':
                $suffix = $operationName == 'create' ? 'Create' : 'Update';
                $operation['requestBody'] = ['required' => true, 'content' => [$this->bodyMediaType($endpoint['request_format'] ?? 'json') => ['schema' => [
                    '$ref' => "#/components/schemas/{$type}{$suffix}Request",
                ]]]];
                $operation['responses'][$operationName == 'create' ? '201' : '200'] = ['description' => $operationName == 'create' ? 'The created resource' : 'The updated resource'] + $single;
                $operation['responses']['400'] = $this->ref('BadRequest');
                $operation['responses']['409'] = $this->ref('Conflict');
                $operation['responses']['422'] = $this->ref('Unprocessable');
                if ($operationName == 'update') {
                    $operation['responses']['404'] = $this->ref('NotFound');
                }
                break;
            case 'delete':
                $operation['responses']['204'] = ['description' => 'Deleted'];
                $operation['responses']['404'] = $this->ref('NotFound');
                $operation['responses']['409'] = $this->ref('Conflict');
                break;
            default:
                $operation['responses']['200'] = ($endpoint['attributes'] ?? [])
                    ? ['description' => $many ? 'The resources' : 'The resource'] + $single
                    : ['description' => 'OK'];
                if (isset($endpoint['fields'])) {
                    if (in_array($endpoint['method'], ApiSpecBuilder::BODY_METHODS)) {
                        $format = $endpoint['request_format'] ?? 'json';
                        $operation['requestBody'] = ['required' => true, 'content' => [$this->bodyMediaType($format) => ['schema' => $this->requestSchema($endpoint['request_type'] ?? $basename, $endpoint['fields'], false, $format)]]];
                    } else {
                        $operation['parameters'] = array_merge($operation['parameters'], $this->fieldParameters($endpoint['fields']));
                    }
                    $operation['responses']['400'] = $this->ref('BadRequest');
                    $operation['responses']['422'] = $this->ref('Unprocessable');
                } elseif (in_array($endpoint['method'], ApiSpecBuilder::BODY_METHODS)) {
                    $operation['requestBody'] = ['content' => [self::JSON_API => ['schema' => ['type' => 'object']]]];
                }
        }
        ksort($operation['responses']);
        return $operation;
    }

    private function summary(?string $operation, string $name, string $label): string
    {
        return match ($operation) {
            'list' => "List $label",
            'show' => "Show $label",
            'related' => Str::headline(Str::after($name, 'related.')) . " of $label",
            'create' => "Create $label",
            'update' => "Update $label",
            'delete' => "Delete $label",
            default => Str::headline($name) . " ($label)",
        };
    }

    /** The fields of a form request as query parameters, for the methods which have no body */
    private function fieldParameters(array $fields): array
    {
        return array_values(array_map(fn($field) => [
            'name' => $field['name'],
            'in' => 'query',
            'required' => (bool)$field['required'],
            'schema' => $field['schema'] ?: ['type' => 'string'],
        ], $fields));
    }

    /** The include query parameter of an operation which exposes relationships */
    private function includeParameters(array $relationships): array
    {
        if (!$relationships) {
            return [];
        }
        return [[
            'name' => 'include',
            'in' => 'query',
            'description' => 'Comma separated relationships to return in `included`: ' . implode(', ', array_keys($relationships)),
            'schema' => ['type' => 'string'],
        ]];
    }

    private function listParameters(string $basename): array
    {
        return [
            ['name' => 'page[number]', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'default' => 1]],
            ['name' => 'page[size]', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1,
                'maximum' => (int)config('bl-backpack.api.json_api.max_page_size', 100),
                'default' => (int)config('bl-backpack.api.json_api.page_size', 25)]],
            ['name' => 'sort', 'in' => 'query', 'description' => 'Comma separated columns, prefix with `-` for descending', 'schema' => ['type' => 'string']],
            ['name' => 'filter', 'in' => 'query',
                'description' => 'Use filter[field]=a,b for membership or filter[field][operator]=value with eq, ne, in, contains, starts, ends, gt, gte, lt, lte, or null (true/false). filter[relation_id]=5 filters on the foreign key of a relationship. filter[search]=term runs the text search of the web list. Dotted relationship paths such as filter[author.name] are only accepted where this API lists them.',
                'style' => 'deepObject', 'explode' => true, 'schema' => ['type' => 'object', 'additionalProperties' => [
                    'oneOf' => [
                        ['type' => 'string'],
                        ['type' => 'object', 'additionalProperties' => ['type' => 'string']],
                    ],
                ]]],
            ['name' => "fields[$basename]", 'in' => 'query', 'description' => 'Comma separated attributes to return', 'schema' => ['type' => 'string']],
        ];
    }
}
