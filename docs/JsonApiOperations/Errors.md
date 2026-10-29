# Errors

Validation failures -> 422 with `source.pointer` of `/data/attributes/<field>`, `/data/relationships/<name>` for relationship
input (`author_id`, `tags`), or `source.parameter` of the field name for query parameters (GET/HEAD). Form requests on the
API (`ApiRequest`) answer the same 422 document for JSON:API requests; plain JSON requests keep their 400 `errors` list. Vetos and relationship-vetoed
deletes -> 409; also 400/401/403/404/415 as JSON:API error documents (`JsonApiNegotiation` middleware, registered on the `web` group).

[Back to the table of contents](../JsonApiOperations.md)
