# Enabling the API

## Enabling the api per controller
A controller gets JSON:API routes only when it opts in with `'json_api_routes' => true,` in its `$crud_config`. The default is `false`,
so no routes are added for a controller that does not set it. Use `$excludeApiRoutes` to trim the routes of an opted-in
controller.

### Read-only routes
Set `'json_api_routes' => 'readonly',` to publish every api route except the writable ones: the write routes `create`, `update` and `destroy` are not registered for that controller, so the API cannot change its data. `$excludeApiRoutes` still applies on top of this.

### MCP tools
Set `'mcp_tools' => true,` in `$crud_config` to also publish the controller's api routes as MCP tools (default `false`). `'mcp_tools' => 'readonly'` publishes only the reads. MCP tools are a subset of the published api routes, so `'json_api_routes' => 'readonly'` always limits them to reads. See [OAuth and MCP](OAuth.md#mcp-tools).

## API routes
When `bl-backpack.api.enabled` is true, each operation's `setup*Routes` method also registers the api equivalent of its
data routes under `bl-backpack.api.prefix` (default `api`) via `ControllerHelper::setupApiRoute()`. API routes are **never nested**: a controller with a `parent` in its `$crud_config` is still `api/{route}`, not `api/{parent}/{id}/{route}`. The client filters by the parent (`filter[product_id]=3`) and sets or changes it with the `<parent>_id` attribute on create and update, so register that attribute (and validate it, e.g. with `in_tenant`). E.g. `GET api/{route}`,
`POST api/{route}`, `PATCH api/{route}/{id}`, `DELETE api/{route}/{id}`. Controllers on the global base route are
excluded unless `bl-backpack.api.include_global` is true, in which case they become `api/global/{route}`. They are named `bl-backpack.api.{basename}.{name}`, use the `api` and `bl_api` middleware groups (JSON:API is
forced, no `Accept` header needed) and run the same controller methods as the browser routes. Every relationship registered for `show` adds a read-only `GET api/{route}/{id}/{relation}`, see [Relationships](Relationships.md). Attaching `MeApiOperation` (as `UserController` does) adds `GET api/{route}/me`, which returns the logged in user as a resource using the `show` attributes, or 401 when nobody is logged in. HTML-only routes
(create/edit forms, popup, dashboard, toggle, row details, inline `field_edit`) are not mirrored.

[Back to the table of contents](../JsonApiOperations.md)
