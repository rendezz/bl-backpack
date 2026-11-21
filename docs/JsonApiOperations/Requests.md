# Requests and list parameters

The List, Show, Create, Update and Delete operations answer JSON:API requests on the **same routes** as the browser.
Send `Accept: application/vnd.api+json` (and the same `Content-Type` for bodies). Tenant security (the API routes are flat, parents are plain filters and attributes, see [Enabling](Enabling.md#api-routes)),
vetos and the `before_*`/`after_*` hooks all run exactly as they do for the browser.

| Request | Operation | Success |
|---|---|---|
| `GET {route}` | List | 200, `data[]`, `meta` (`total`, `current_page`, `per_page`, `last_page`, `from`, `to`), `links` |
| `POST {route}/search` | List (same as GET, parameters in the query string or JSON body) | 200, `data[]`, `meta` (`total`, `current_page`, `per_page`, `last_page`, `from`, `to`), `links` |
| `GET {route}/{id}` | Show | 200 |
| `POST {route}` | Create | 201 + `Location` |
| `GET {route}/{id}/{relation}` | The related resource(s) of a registered relationship, see [Relationships](Relationships.md) | 200 |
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
| `page[number]`, `page[size]` | Paging. `size` defaults to the server's page size and is capped at the server's maximum. |
| `sort` | Comma separated columns, prefix with `-` for descending, e.g. `sort=-created_at,name`. |
| `filter[col]=a,b` | Membership filter (`IN`). |
| `filter[col][operator]=value` | Operator filter: `eq`, `ne`, `in`, `contains`, `starts`, `ends`, `gt`, `gte`, `lt`, `lte`, `null` (`true`/`false`). |
| `filter[relation_id]=5` | Filter on the foreign key of a relationship, e.g. `filter[team_id]=5` for the `team` relationship. Membership and operators work the same way. |
| `filter[search]=term` | The text search of the web list: the searchable attributes, matched the same way as the web (ORed together, then ANDed with the other filters). |
| `include` | Comma separated relationships returned in `included`, see [Relationships](Relationships.md). |
| `fields[type]` | Comma separated attributes and relationships to return for that type. |

Only attributes and relationship foreign keys listed for the operation can be filtered or sorted, so a column that is not
returned to you cannot be probed. Dotted relationship filters, such as `filter[author.name]`, are only accepted where the API lists them.
Invalid filters, operators or sort columns return `400`.

## Notes
- Anything not using the JSON:API media type behaves as before.

[Back to the table of contents](../JsonApiOperations.md)
