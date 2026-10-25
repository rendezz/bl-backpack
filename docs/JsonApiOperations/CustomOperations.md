# Custom operations

## Writing your own JSON:API operation
`docs/examples/ExampleJsonApiOperation.php` is a complete custom operation trait (`POST {route}/{id}/example`). It shows
the route and api route registration, `setupExampleDefaults()` (registers the attributes and their types for the custom `example` operation, as `setup{Operation}Defaults()` does for custom operations),
`setupExampleOperation()` (operation specific crud setup such as vetos), `not_json_abort()` (415 for non JSON:API requests),
`jsonApiGate()`, the `before_*`/`after_*` hooks and the JSON:API response. Copy it and adapt it, renaming `example` to your operation name.

## A form request for a custom operation
`create` and `update` take their rules from `$this->crud->setValidation()`. Any other operation can register its own form
request (any `FormRequest`, its `rules()` are used) in its `setup{Operation}Defaults()` method, next to its attributes:
```php
protected function setupArchiveDefaults()
{
    $this->registerApiAttributes('archive', ['name'], [], false);
    $this->registerApiRequest('archive', ArchiveRequest::class);
}

public function archive($id)
{
    $input = $this->validateApiRequest();   // the validated input, throws the usual validation error otherwise
    ...
}
```
The spec uses the same rules for the input of that endpoint (OpenAPI and Postman): a request body for POST/PUT/PATCH, query
parameters (one per rule key) for the other methods such as GET. `validateApiRequest()` validates the query parameters of a GET as they are,
and flattens the JSON:API document of a POST/PUT/PATCH into normal input first (relationships become `<name>_id`), answers an invalid document or an attribute
the rules don't know with a JSON:API error, and then validates. `registerApiRequest()` refuses `create` and `update`.

### The request type
The optional third argument is the JSON:API `type` the request document must use. It overrides the controller basename, which is the default:
```php
$this->registerApiRequest('archive', ArchiveRequest::class, 'archived-user');
```
The type applies to the request body only, both in validation and in the api spec (`data.type` of the body). Responses keep their own type (`jsonApiExposedType()`).

See [API spec](ApiSpec.md) for how these rules are turned into the generated schemas.

[Back to the table of contents](../JsonApiOperations.md)
