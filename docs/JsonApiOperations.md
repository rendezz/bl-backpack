# JSON:API support in the CRUD operations

The List, Show, Create, Update and Delete operations answer JSON:API requests on the **same routes** as the browser.
Send `Accept: application/vnd.api+json` (and the same `Content-Type` for bodies).

## Table of contents

1. [Requests and list parameters](JsonApiOperations/Requests.md): the routes, the response of each operation, `page`, `sort`, `filter` and `fields`.
2. [Enabling the API](JsonApiOperations/Enabling.md): opting a controller in and the API routes it gets.
3. [Attributes](JsonApiOperations/Attributes.md): the default deny allowlist, sensitive attributes and `bl-backpack:api_audit`.
4. [Relationships](JsonApiOperations/Relationships.md): exposing relations, linkage, `include` and sparse fieldsets.
5. [Errors](JsonApiOperations/Errors.md): the status codes and error documents.
6. [Custom operations](JsonApiOperations/CustomOperations.md): writing your own JSON:API operation and its form request.
7. [Authentication (Sanctum)](JsonApiOperations/Authentication.md): bearer tokens, abilities and custom login/refresh values.
8. [API spec (OpenAPI, Postman)](JsonApiOperations/ApiSpec.md): generating the spec, request bodies and Postman.
9. [API spec documentation](JsonApiOperations/ApiSpecDocumentation.md): documentation links and embedded Markdown.
10. [OAuth and MCP](JsonApiOperations/OAuth.md): OAuth 2.1 server and MCP endpoint for claude.ai connectors.

The example custom operation is in [`docs/examples/ExampleJsonApiOperation.php`](examples/ExampleJsonApiOperation.php). A CRUD controller with JSON:API enabled is in [`docs/examples/ExampleCrudController.php`](examples/ExampleCrudController.php).
