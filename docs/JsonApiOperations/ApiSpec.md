# API spec (OpenAPI, Postman)

`php artisan bl-backpack:api_spec [--output-dir=] [--base-url=] [--name=] [--only=openapi,postman]` (also available as
`bl-backpack:postman`) inspects every route named `bl-backpack.api.*` and its controller and writes, by default to
`public/bl-backpack/api/`:

- `openapi.json`: an OpenAPI 3.0.3 document. One tag per controller, the paths and methods of the routes, the exposed attributes
  as `<Name>Attributes` / `<Name>Resource` schemas (types come from the database columns, computed attributes are untyped),
  `<Name>CreateRequest` / `<Name>UpdateRequest` request bodies, bearer auth, and the JSON:API error responses. When [OAuth](OAuth.md) is enabled it also has an `OAuth` tag (discovery metadata, register, authorize, token) and an `AI Integration` tag (`/mcp`), plus an `oauth2` security scheme. The title is
  `bl-backpack.api.name`, the version `bl-backpack.api.version`.
- `bl-backpack.postman_collection.json` and `bl-backpack.postman_environment.json`: a Postman v2.1 collection plus environment.

## Request bodies
The request bodies are derived from the rules of the controller's form request, never from its `setupCreateOperation()` /
`setupUpdateOperation()` (those are not run). For a controller to be read:

1. its request extends `Baseline\Backpack\Requests\CreateUpdateRequest` (which provides `getCreateRules()` / `getUpdateRules()`
   from `addCommonRules()`, `addCreateRules()` and `addUpdateRules()`), and
2. the controller sets it in `setup()`, after `$this->setupController()`: `$this->crud->setValidation(MyRequest::class);`

The builder boots the controller with an operation name that has no `setupXxxOperation()` and reads `$crud->getFormRequest()`.
Controllers which don't match get an empty body and a warning (there is no fallback to the fields of the operation setups), as do
requests whose rules can't be read on the console (e.g. rules which use `request()->input()`). `bl-backpack:create_controller`,
`bl-backpack:create_request` and `bl-backpack:create_mvc` generate this pattern.

The rules of a custom operation's form request (see [Custom operations](CustomOperations.md#a-form-request-for-a-custom-operation)) are read the same way.
Every rule key becomes an attribute (the tenant foreign key, dotted and `*` keys are skipped), `<name>_id` keys become
relationships. The rules give the schema: `required` (not with `nullable`/`sometimes`), `integer`, `numeric`/`decimal`, `boolean`,
`array`, `email`, `url`, `uuid`, `date`, `date_format`, `in:` (enum), `min`/`max`/`between` (length, value or items by type) and
`nullable`. `confirmed` adds a `<name>_confirmation` field. Postman prefills the Create and Update bodies with these fields.

## Postman
Postman requests are grouped into `Auth` and one folder per controller basename. All variables are prefixed `bl_backpack_` by default (the `variable_prefix` of ApiSpecBuilder replaces it): `bl_backpack_base_url`, `bl_backpack_username`, `bl_backpack_password` (the Login body placeholders, fill them in the environment) and `bl_backpack_token`. The Login and Refresh requests store the returned
token in the environment (`bl_backpack_token`), which every other request sends as its bearer token; Logout clears it.
When [OAuth](OAuth.md) is enabled (`bl-backpack.api.oauth.enabled`) the collection also has an `OAuth` folder: the two discovery documents, Register client, Authorize (a PKCE verifier and challenge are generated in its pre-request script; open its URL in a browser, then put the returned `code` in the environment), Token requests for the authorization code, refresh and client credentials grants. The token requests store the access token in `bl_backpack_token`, so every other request uses it. The environment gets `bl_backpack_oauth_client_id`, `_client_secret`, `_redirect_uri` (default `https://oauth.pstmn.io/v1/callback`, which must be in `bl-backpack.api.oauth.allowed_redirect_uris` for Register client to work), `_code_verifier`, `_code_challenge`, `_code` and `_refresh_token`. The collection also has an `AI Integration` folder with the MCP `initialize` / `tools/list` requests, which use the same access token.
Requires `bl-backpack.api.enabled`.

For the links and embedded Markdown documentation of these outputs, see [API spec documentation](ApiSpecDocumentation.md).

[Back to the table of contents](../JsonApiOperations.md)
