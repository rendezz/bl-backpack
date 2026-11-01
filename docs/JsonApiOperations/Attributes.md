# Attributes

## The api is default deny
An opted-in controller **declares what each operation exposes**. Register the allowlist in the controller's API defaults, using the same format as `fetch_attributes` of the `FetchOperation`:
- for the built-in CRUD operations (`list`, `show`, `create`, `update`, `delete`, ...) in one `setupApiDefaults()` method,
- for a custom operation in its own `setup{Operation}Defaults()` method (see [Custom operations](CustomOperations.md#writing-your-own-jsonapi-operation)).

```php
protected function setupApiDefaults()
{
    $this->registerApiAttributes('show', [
        'name',                                              // a model attribute
        'email',
        'status' => fn($entry) => $entry->status->label(),   // a computed value (must be a Closure)
    ], [
        'status' => ['type' => 'string'],                    // json schema for attributes which aren't model columns
    ]);
}
```
The third argument is optional. It sets the json schema type of an attribute, which overrides the one read from the column.
Use it for computed attributes, which have no column to read a type from.

Instead of an array, the attributes can be an `ApiAttributesResource` (`Baseline\Backpack\Helpers\JsonApi\ApiAttributesResourceHelper`),
an abstract `JsonResource`. `exposedAttributes()` lists only the names, which documentation and exposure limits use.
`toArray()` (from `JsonResource`) returns the computed values of one entry, keyed by name, and is only called when a value
is needed. The entry is `$this->resource`:
```php
class ShowUserAttributes extends ApiAttributesResourceHelper
{
    public function exposedAttributes(): array
    {
        return ['name', 'email', 'status'];
    }

    public function toArray(Request $request): array
    {
        return [
            'name' => $this->resource['name'],
            'email' => $this->resource['email'],
            'status' => $this->resource->status->label(),
        ];
    }
}

$this->registerApiAttributes('show', new ShowUserAttributes(), [
    'status' => ['type' => 'string'], // computed attributes still need their json schema here
]);
```
Because `exposedAttributes()` returns names only, the API spec can't infer the json schema of a computed name, so declare it in the third argument.

The fourth argument, `$many`, is also optional. It tells the API spec whether the operation returns a list of entries
(`true`) or a single entry (`false`). It defaults to `true` for `list` and `false` for every other operation. The API spec
documents each operation's response with the attributes that operation registered, as a single resource or a list.
```php
$this->registerApiAttributes('export', ['name', 'email'], [], true); // a custom operation returning a list
```

The first argument can also be a list of operations, which all get the same registration, e.g.
`registerApiAttributes(['show', 'update'], ['name', 'email'])`. `registerApiRelationships()`, `registerApiRequest()` and
`registerApiDocumentation()` accept a list in the same way.

An operation without a registration exposes only its id, so an unregistered operation is never a data leak.
`[]` exposes only the id. The primary key and tenant foreign key are never part of `attributes`.
The API spec and `bl-backpack:api_audit` use the same per-operation lists.

- **Sensitive attributes are refused.** An attribute that is in the model's `$hidden`, or whose name contains
  `password`, `secret`, `token`, `api_key`, `private_key` or `remember`, makes the request fail with an exception (a developer
  error, not a client one). To really expose one, list it in `public static $crud_config = ['json_api_allow_sensitive' => ['api_token'], ...];`.
  This is a name check: a computed value built from a sensitive column under an innocent name can't be detected.
- **Writes are not restricted to exposed attributes.** Clients may send any model input, including write-only values
  such as a password and relationship inputs mapped to `author_id` / `tags`. Normal request validation and the model's
  mass-assignment rules still apply. The tenant foreign key is always rejected.
- **Filter and sort.** A plain name is filterable and sortable. A computed value (`'name' => fn($entry) => ...`) is too, when its
  name is a real table column, and it sorts/filters on that column (not on the computed value). Other computed names and fixed
  literals are not queryable.
- **Transformer alternative.** `'json_api_transformer' => MyTransformer::class,` in `$crud_config` (class with `transform($entry): array`)
  also satisfies the requirement, but then you own what it returns. It is not audited, and filter/sort is limited to the
  key unless you set `'json_api_filterable'` / `'json_api_sortable'` in `$crud_config`.
- **Secrets.** `GET .../{id}/secret` (SecretOperation) is refused for api requests unless the secret attribute is listed in
  `$crud_config['json_api_allow_sensitive']`.

Run `php artisan bl-backpack:api_audit` to list what each operation exposes (add a controller basename, e.g. `bl-backpack:api_audit Product`, to audit just that controller). It exits with a failure when an operation
exposes hidden or sensitive attributes, so it can run in CI. `bl-backpack:create_controller` and `bl-backpack:create_mvc`
generate the `setup{Operation}Defaults()` registrations from the field list, leaving out anything sensitive looking.

[Back to the table of contents](../JsonApiOperations.md)
