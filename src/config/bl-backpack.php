<?php

return [
    'google_api_key' => env('GOOGLE_API_KEY'),
    // schema folders
    'schema_folders' => [
        'default' => 'app/Schema/Admin',
        // add additional prefixes here
        //'api.enduser' => 'app/Schema/EndUser',
    ],
    'api' => [
        // the name of the api, used e.g. as the title of the generated OpenAPI spec and the name of the Postman collection
        'name' => env('BL_BACKPACK_API_NAME', 'bl-backpack API'),
        // the version of the api in the generated OpenAPI spec
        'version' => env('BL_BACKPACK_API_VERSION', '1.0.0'),
        // set to false to disable the api routes (token endpoints and crud routes)
        'enabled' => env('BL_BACKPACK_API_ENABLED', false),
        // the global base route (tenant.global_baseroute) controllers are excluded from the api unless this is true
        'include_global' => false,
        // url prefix for all api routes (the token endpoints are POST {prefix}/auth/login, /logout, /refresh)
        'prefix' => 'api/bl-backpack/v1',
        // url prefix for the auth routes (the token endpoints are POST {prefix}/{auth_route_group}/login, /logout, /refresh)
        'auth_route_group' => 'auth',
        // the name of the key holding the bearer token in the login and refresh responses
        'token_key' => 'token',
        // global documentation of the whole api, shown in the OpenAPI and Postman descriptions and as the MCP server instructions.
        // Either a markdown string, the name of a view (rendered with Blade, e.g. 'api.global-docs'), or the path to a markdown file.
        // A view name is tried first, then a file path, otherwise the value is used as is.
        'global_documentation' => env('BL_BACKPACK_API_GLOBAL_DOCS'),
        // links to the documentation of the api, added to the generated OpenAPI (externalDocs of the tags and operations)
        // and Postman (descriptions) specs. A controller can also define apiDocs(): array, same format as 'links[basename]'
        'docs' => [
            // url template for every endpoint, placeholders: {basename}, {operation} (list, show, create, ...), {name}
            // e.g. 'https://docs.example.com/api/{basename}#{operation}'
            'url' => env('BL_BACKPACK_API_DOCS_URL'),
            // explicit links by controller basename (or 'auth'), keyed by operation, endpoint name or '*' (the whole controller)
            // e.g. 'invoice' => ['*' => 'https://docs.example.com/invoices', 'create' => 'https://docs.example.com/invoices/new']
            'links' => [],
        ],
        // OAuth 2.1 authorization server and MCP endpoint (e.g. for claude.ai custom connectors), see docs/JsonApiOperations/OAuth.md
        // Issues Sanctum personal access tokens, so tenant scoping, abilities and enabled checks are unchanged.
        'oauth' => [
            'enabled' => env('BL_BACKPACK_OAUTH_ENABLED', false),
            // endpoints: {path}/authorize, {path}/token, {path}/register
            'path' => 'oauth',
            // the MCP (streamable HTTP) endpoint
            'mcp_path' => 'mcp',
            // scopes become the token abilities: 'jsonapi' (everything), 'crud:<basename>:<operation>' or 'global'
            'scopes' => [
                'jsonapi' => 'Access the API as you',
            ],
            'default_scopes' => ['jsonapi'],
            'access_token_minutes' => 60,
            'refresh_token_days' => 30,
            'auth_code_minutes' => 5,
            // allows dynamic client registration (POST {path}/register)
            'registration_enabled' => true,
            // redirect URIs a dynamically registered client may use (exact match, loopback hosts may use any port)
            'allowed_redirect_uris' => [
                'https://claude.ai/api/mcp/auth_callback',
                'https://claude.com/api/mcp/auth_callback',
                'http://localhost/callback',
                'http://127.0.0.1/callback',
                'https://oauth.pstmn.io/v1/callback',
            ],
        ],
        'json_api' => [
            // clients send Accept: application/vnd.api+json to the normal crud routes
            'page_size' => 25,
            'max_page_size' => 100,
        ],
    ],
    'validation' => [
        'numbers_supported' => ['ZA', 'US', 'GB'],
    ],
    'menu' => [
        'sections' => [
            [
                'name' => 'main',
                'label' => 'Main'
            ],
            [
                'name' => 'tenant',
                'label' => 'System'
            ]
        ]
    ]
];
