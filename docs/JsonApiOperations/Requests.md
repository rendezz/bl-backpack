# Requests and list parameters

The List, Show, Create, Update and Delete operations answer JSON:API requests on the **same routes** as the browser.
Send `Accept: application/vnd.api+json` (and the same `Content-Type` for bodies). Tenant/parent security,
vetos and the `before_*`/`after_*` hooks all run exactly as they do for the browser.

| Request | Operation | Success |
|---|---|---|
| `GET {route}` | List | 200, `data[]`, `meta.total`, `links` |
| `POST {route}/search` | List (same as GET, parameters in the query string or JSON body) | 200, `data[]`, `meta.total`, `links` |
| `GET {route}/{id}` | Show | 200 |
| `POST {route}` | Create | 201 + `Location` |
| `PATCH {route}/{id}` | Partial update, see below (`PUT` = full update) | 200 |
| `DELETE {route}/{id}` | Delete | 204 |

Resource `type` is the controller basename. Relationships in the payload are mapped to input:
to-one `author` -> `author_id`, to-many `tags` -> `tags` (array of ids).

## Partial updates
`PATCH` only changes what it sends. Send one or several attributes and/or relationships; anything omitted is left untouched and its
`required` rules are not applied (sent fields are still fully validated). Relationships: omitted = unchanged, to-one `{"data": null}` clears it,
to-many `data: [...]` replaces the set and `data: []` detaches all.

```json
{"data": {"type": "post", "id": "5", "attributes": {"title": "New title"}, "relationships": {"tags": {"data": [{"type": "tag", "id": "2"}]}}}}
```

`PUT` remains a full update with the complete validation rules.

## List parameters
The list is identical on `GET {route}` and `POST {route}/search`. On `POST /search` the same parameters may be sent in the query string or in a JSON body.

| Parameter | Purpose |
|---|---|
| `page[number]`, `page[size]` | Paging. `size` defaults to `bl-backpack.api.json_api.page_size` and is capped by `bl-backpack.api.json_api.max_page_size`. |
| `sort` | Comma separated columns, prefix with `-` for descending, e.g. `sort=-created_at,name`. |
| `filter[col]=a,b` | Membership filter (`IN`). |
| `filter[col][operator]=value` | Operator filter: `eq`, `ne`, `in`, `contains`, `starts`, `ends`, `gt`, `gte`, `lt`, `lte`, `null` (`true`/`false`). |
| `filter[search]=term` | The web list's text search: every crud column that is an exposed attribute, plus columns with their own `searchLogic`, matched the same way as the web (ORed together, then ANDed with the other filters). |
| `include` | Comma separated registered relationships returned in `included`, see [Relationships](Relationships.md). |
| `fields[type]` | Comma separated attributes and relationships to return for that type. |

Filter and sort columns default to the plain attributes registered for the list operation (plus the key), so a client can
never probe a column it cannot see. Narrow them with `'json_api_filterable'` / `'json_api_sortable'` in `$crud_config`
(anything not exposed is ignored). Dotted relationship filters, such as `filter[author.name]`, must be listed in `'json_api_filterable'`.
Invalid filters, operators or sort columns return `400`.

## Notes
- Anything not using the JSON:API media type behaves as before.

[Back to the table of contents](../JsonApiOperations.md)
