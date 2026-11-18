# API spec documentation: links and embedded docs

## Global documentation
Publish one piece of documentation for the whole api. It is added to the OpenAPI `info.description`, the Postman
collection description, and the MCP server `instructions` (sent on `initialize`). Set it in config or `.env`:

```env
BL_BACKPACK_API_GLOBAL_DOCS=api.global-docs
```

`bl-backpack.api.global_documentation` accepts:
1. a view name (checked first), rendered with Blade, e.g. `resources/views/api/global-docs.blade.php`
2. a path to a Markdown file that exists on disk
3. a literal Markdown string

## Documentation links
Link the generated specs to your own documentation (OpenAPI `externalDocs` on tags and operations, Postman descriptions).
A link is looked up per endpoint by operation (`list`, `show`, `create`, `update`, `delete`, ...), then endpoint name, then `*`
(the whole controller), in this order:

1. the controller: `public function apiDocs(): array { return ['*' => 'https://docs.example.com/invoices', 'create' => '...']; }`
2. config `bl-backpack.api.docs.links[basename]` (same format; the token endpoints use the basename `auth`)
3. the config `bl-backpack.api.docs.url` template (env `BL_BACKPACK_API_DOCS_URL`) with `{basename}`, `{operation}` and `{name}`,
   e.g. `https://docs.example.com/api/{basename}#{operation}`. The controller level link is the template without the anchor.

## Embedded documentation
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

The built-in `ListOperation`, `ShowOperation`, `ShowApiOperation`, `CreateOperation`, `UpdateOperation`, `DeleteOperation`, and
`SecretOperation` traits register default operation documentation during route setup. Controllers using those traits can
replace or extend the registry with `registerApiDocumentation('operation', $markdown)` and
`registerApiCollectionDocumentation($markdown)`. `apiDocumentation('operation')` retrieves an operation entry and
`apiDocumentation()` retrieves the collection entry. The route metadata carries the registered Markdown into
`ApiSpecBuilder`, so generated specs include it even though the builder inspects a fresh controller instance.

The authentication routes (`login`, `logout`, and `refresh`) use the same registry and route metadata. Their generated
documentation describes credential authentication, token revocation, and token rotation respectively. The collection
documentation is included on the OpenAPI `Auth` tag and Postman `Auth` folder, while each operation’s documentation is
included on its endpoint/request by `ApiSpecBuilder`.

Secrets (`secret` operation) without `$crud_config['json_api_allow_sensitive']` are left out, because the secret operation refuses them (`-v` lists them).

[Back to the table of contents](../JsonApiOperations.md)
