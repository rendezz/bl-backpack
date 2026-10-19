# JSON:API support in the CRUD operations

The List, Show, Create, Update and Delete operations answer JSON:API requests on the **same routes** as the browser.
Send `Accept: application/vnd.api+json` (and the same `Content-Type` for bodies). Tenant/parent security,
vetos and the `before_*`/`after_*` hooks all run exactly as they do for the browser.

| Request | Operation | Success |
|---|---|---|
| `GET {route}` | List | 200, `data[]`, `meta.total`, `links` |
| `GET {route}/{id}` | Show | 200 |
| `POST {route}` | Create | 201 + `Location` |
| `PATCH {route}/{id}` | Update (`PUT` still works) | 200 |
| `DELETE {route}/{id}` | Delete | 204 |

Resource `type` is the controller basename. Relationships in the payload are mapped to input:
to-one `author` -> `author_id`, to-many `tags` -> `tags` (array of ids).

## List parameters
`page[number]`, `page[size]` (max `bl-backpack.api.json_api.max_page_size`), `sort=-name,id`, `filter[col]=a,b`,
`fields[type]=a,b`. Filter/sort columns default to the plain attributes in `apiAttributes()` (plus the key), so a client can
never probe a column it cannot see. Narrow them with the controller properties `$json_api_filterable` / `$json_api_sortable`
(anything not exposed is ignored). `include` is not supported (400).

## Attributes: the api is default deny
Every route is available to the api, so a controller **must declare what it exposes**. Until it does, every JSON:API
request to it (list, show, create, update and delete, on the api and on the browser routes) is answered with a 403 and a
warning is logged. Nothing falls back to "all the columns of the model".

Declare an allowlist on the controller, using the same format as `fetch_attributes` of the `FetchOperation`:
```php
public function apiAttributes(): array
{
    return [
        'name',                                              // a model attribute
        'email',
        'status' => fn($entry) => $entry->status->label(),   // a computed value (must be a Closure)
    ];
}
```
`[]` exposes only the id. The primary key and tenant foreign key are never part of `attributes`.

- **Sensitive attributes are refused.** An attribute that is in the model's `$hidden`, or whose name contains
  `password`, `secret`, `token`, `api_key`, `private_key` or `remember`, makes the request fail with an exception (a developer
  error, not a client one). To really expose one, list it in `protected $json_api_allow_sensitive = ['api_token'];`.
  This is a name check: a computed value built from a sensitive column under an innocent name can't be detected.
- **Writes are not restricted to exposed attributes.** Clients may send any model input, including write-only values
  such as a password and relationship inputs mapped to `author_id` / `tags`. Normal request validation and the model's
  mass-assignment rules still apply. The tenant foreign key is always rejected.
- **Transformer alternative.** `protected $json_api_transformer = MyTransformer::class;` (class with `transform($entry): array`)
  also satisfies the requirement, but then you own what it returns. It is not audited, and filter/sort is limited to the
  key unless you set `$json_api_filterable` / `$json_api_sortable`.
- **Secrets.** `GET .../{id}/secret` (SecretOperation) is refused for api requests unless the secret attribute is listed in
  `$json_api_allow_sensitive`.

Run `php artisan bl-backpack:api_audit` to list what each controller exposes. It exits with a failure when a
controller exposes hidden or sensitive attributes (and, with `--strict`, when one hasn't declared its attributes), so it can
run in CI. `bl-backpack:create_controller` and `bl-backpack:create_mvc` generate `apiAttributes()` from the field list,
leaving out anything sensitive looking.

## Errors
Validation failures -> 422 with `source.pointer` of `/data/attributes/<field>`; vetos and relationship-vetoed
deletes -> 409; also 400/401/403/404/415 as JSON:API error documents (`JsonApiNegotiation` middleware, registered on the `web` group).

## Notes
- Anything not using the JSON:API media type behaves as before.

## API routes
When `bl-backpack.api.enabled` is true, each operation's `setup*Routes` method also registers the api equivalent of its
data routes under `bl-backpack.api.prefix` (default `api`) via `ControllerHelper::setupApiRoute()`, e.g. `GET api/{route}`,
`POST api/{route}`, `PATCH api/{route}/{id}`, `DELETE api/{route}/{id}`. Controllers on the global base route are
excluded unless `bl-backpack.api.include_global` is true, in which case they become `api/global/{route}`. They are named `bl-backpack.api.{basename}.{name}`, use the `api` and `bl_api` middleware groups (JSON:API is
forced, no `Accept` header needed) and run the same controller methods as the browser routes. HTML-only routes
(create/edit forms, popup, dashboard, toggle, row details, inline `field_edit`) are not mirrored.

## API spec (OpenAPI, Postman)
`php artisan bl-backpack:api_spec [--output-dir=] [--base-url=] [--name=] [--only=openapi,postman]` (also available as
`bl-backpack:postman`) inspects every route named `bl-backpack.api.*` and its controller and writes, by default to
`public/bl-backpack/api/`:

- `openapi.json`: an OpenAPI 3.0.3 document. One tag per controller, the paths and methods of the routes, the exposed attributes
  as `<Name>Attributes` / `<Name>Resource` schemas (types come from the database columns, computed attributes are untyped),
  `<Name>CreateRequest` / `<Name>UpdateRequest` request bodies, bearer auth, and the JSON:API error responses. The title is
  `bl-backpack.api.name`, the version `bl-backpack.api.version`.
- `bl-backpack.postman_collection.json` and `bl-backpack.postman_environment.json`: a Postman v2.1 collection plus environment.

### Documentation links and embedded documentation
Link the generated specs to your own documentation (OpenAPI `externalDocs` on tags and operations, Postman descriptions).
A link is looked up per endpoint by operation (`list`, `show`, `create`, `update`, `delete`, ...), then endpoint name, then `*`
(the whole controller), in this order:

1. the controller: `public function apiDocs(): array { return ['*' => 'https://docs.example.com/invoices', 'create' => '...']; }`
2. config `bl-backpack.api.docs.links[basename]` (same format; the token endpoints use the basename `auth`)
3. the config `bl-backpack.api.docs.url` template (env `BL_BACKPACK_API_DOCS_URL`) with `{basename}`, `{operation}` and `{name}`,
   e.g. `https://docs.example.com/api/{basename}#{operation}`. The controller level link is the template without the anchor.

Controllers can embed Markdown documentation directly in both generated outputs by defining
`public function apiDocumentation(?string $operation = null): string`. When called without an operation, the method
must return the collection/controller documentation. When called with an operation name (`list`, `show`, `create`,
`update`, `delete`, or a custom operation), it must return documentation for that operation. The returned Markdown is
added as the OpenAPI tag/operation description and as the Postman folder/request description:

```php
public function apiDocumentation(?string $operation = null): string
{
    if ($operation === 'create') {
        return 'Use this operation to create an invoice.';
    }

    if ($operation !== null) {
        return "Documentation for the `$operation` operation.";
    }

    return <<<'MARKDOWN'
## Invoices

Invoices belong to the current tenant. Use `status` to filter outstanding invoices.
MARKDOWN;
}
```

The method is called while the controller is inspected for the spec and should return static documentation only; it
should not depend on an HTTP request or authenticated user. Returning an empty string omits embedded documentation.

The built-in `ListOperation`, `ShowOperation`, `CreateOperation`, `UpdateOperation`, `DeleteOperation`, and
`SecretOperation` traits register default operation documentation during route setup. Controllers using those traits can
replace or extend the registry with `registerApiDocumentation('operation', $markdown)` and
`registerApiCollectionDocumentation($markdown)`. `apiDocumentation('operation')` retrieves an operation entry and
`apiDocumentation()` retrieves the collection entry. The route metadata carries the registered Markdown into
`ApiSpecBuilder`, so generated specs include it even though the builder inspects a fresh controller instance.

The authentication routes (`login`, `logout`, and `refresh`) use the same registry and route metadata. Their generated
documentation describes credential authentication, token revocation, and token rotation respectively. The collection
documentation is included on the OpenAPI `Auth` tag and Postman `Auth` folder, while each operation’s documentation is
included on its endpoint/request by `ApiSpecBuilder`.

Routes of controllers which haven't declared `apiAttributes()` are left out, because they answer a 403 (`-v` lists them).

The request bodies are derived from the rules of the controller's form request, never from its `setupCreateOperation()` /
`setupUpdateOperation()` (those are not run). For a controller to be read:

1. its request extends `Baseline\Backpack\Requests\CreateUpdateRequest` (which provides `getCreateRules()` / `getUpdateRules()`
   from `addCommonRules()`, `addCreateRules()` and `addUpdateRules()`), and
2. the controller sets it in `setup()`, after `$this->setupController()`: `$this->crud->setValidation(MyRequest::class);`

The builder boots the controller with an operation name that has no `setupXxxOperation()` and reads `$crud->getFormRequest()`.
Controllers which don't match get an empty body and a warning (there is no fallback to the fields of the operation setups), as do
requests whose rules can't be read on the console (e.g. rules which use `request()->input()`). `bl-backpack:create_controller`,
`bl-backpack:create_request` and `bl-backpack:create_mvc` generate this pattern.

Every rule key becomes an attribute (the tenant foreign key, dotted and `*` keys are skipped), `<name>_id` keys become
relationships. The rules give the schema: `required` (not with `nullable`/`sometimes`), `integer`, `numeric`/`decimal`, `boolean`,
`array`, `email`, `url`, `uuid`, `date`, `date_format`, `in:` (enum), `min`/`max`/`between` (length, value or items by type) and
`nullable`. `confirmed` adds a `<name>_confirmation` field. Postman prefills the Create and Update bodies with these fields.

Postman requests are grouped into `Auth` and one folder per controller basename. All variables are
prefixed `bl_backpack_`: `bl_backpack_base_url`, `bl_backpack_username`, `bl_backpack_password` (the Login body placeholders, fill them in the environment) and `bl_backpack_token`. The Login and Refresh requests store the returned
token in the environment (`bl_backpack_token`), which every other request sends as its bearer token; Logout clears it.
Requires `bl-backpack.api.enabled`.

## Authentication (Sanctum)
`backpack_user()` resolves the `backpack` guard, so making that guard accept Sanctum tokens makes the whole
package (access checks, tenant scoping, enabled checks) work for API clients unchanged.

1. `composer require laravel/sanctum`, publish and run its migration, add `HasApiTokens` to the user model.
2. In `config/auth.php` use the package driver (session first, then `Authorization: Bearer`):
   ```php
   'guards' => ['backpack' => ['driver' => 'bl-backpack', 'provider' => 'users']],
   ```
3. Issue tokens: `$user->createToken('client', ['jsonapi'])->plainTextToken`.

Token requests: no session is used; the tenant is always the token owner's tenant; CSRF is skipped for
bearer requests only (the CSRF middleware in the `web` group is wrapped by `CsrfUnlessBearer`); missing/invalid
tokens give a JSON:API 401, disabled users/tenants a 403.
Abilities: `jsonapi` (everything), or `crud:<basename>:<operation>` (e.g. `crud:invoice:list`); the `global`
ability is additionally required on the global base route. Browser sessions are unaffected.
