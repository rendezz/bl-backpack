# Relationships

Like attributes, the relationships of a response are default deny: an operation exposes only the relationships the controller declares
by overriding `apiRelationships()`. It returns the operation => relationships, one key per operation. The key of a relationship is the
relation method on the model, the value is the basename of the controller of the related resource:
```php
protected function apiRelationships(): array
{
    return ['show' => ['author' => 'user', 'tags' => 'tag']];
}
```
Declaring `apiRelationships()` is optional. A controller without relationships doesn't define it, and the package doesn't define it either,
so it can't clash with another trait which declares the same method.

`apiRelationships()` is the only way to declare relationships. It needs no crud panel and no `setup{Operation}Defaults()`, because the routes of
the relationships (`GET api/{route}/{id}/{relation}`) are built while routes load, when no controller is set up.
The related controller must have opted in (`'json_api_routes' => true`) and the attributes of an included resource are what that
controller registered for its `show` operation (the same sensitive attribute checks apply). A relation which is not a supported Eloquent
relation or a related controller which can't be found throws a `LogicException`.

### Polymorphic relations (`MorphTo`)

A `MorphTo` relation can point at several models, so it has no single related controller. Register it with a map of morph alias
(a key of `Relation::morphMap()`, or the model class when there is no morph map) => basename of the controller of that type:
```php
return ['show' => ['commentable' => ['post' => 'post', 'video' => 'video']]];
```
Each target controller must have opted in to the api. A `MorphTo` registered with a single basename, or a map for a relation which isn't a `MorphTo`, throws a `LogicException`.

- **Linkage.** Read from the `commentable_type` / `commentable_id` columns (no query): `{"type": "<exposed type of that controller>", "id": "7"}`, `null` when empty
  or when the stored type isn't in the map (default deny, also in `included` and on the related endpoint).
- **Include and related endpoint.** `?include=commentable` eager loads the relation and each related model is rendered by the controller its type maps to, so the
  attributes are those of that controller's `show` operation. `GET api/comment/5/commentable` answers one resource of whichever type. A token needs `jsonapi` or `crud:<basename>:show`
  for **every** controller in the map (403 otherwise).
- **Writing.** A to-one relationship document sends `{"type": "post", "id": "5"}`. The id is mapped to `commentable_id` as usual and the type to `commentable_type`, which is kept only
  when the request's rules list it, so validate it against the map (the type is the exposed type of the related controller, equal to the morph alias unless it is overridden):
  `'commentable_type' => ['required', Rule::in(['post', 'video'])]`.
- **OpenAPI.** The relationship's `type` is documented as an enum of all the mapped types.
- Not supported: filtering on the morph columns through relationships, and eager loading relations of the related models (`morphWith`).

### Model methods which are not relations

A model method which returns a single model or a list of models of another type (not an Eloquent relation) can be registered the same way.
The method must declare its return type: a model class (single entry) or `array`, `iterable` or a `Collection` (list). Without a declared
return type the method is called to find out whether it is a relation, and a non-relation throws a `LogicException` asking for the return type.
For example, an `Order` model with a method returning one model and one returning a collection:
```php
// App\Models\Order
use Illuminate\Support\Collection;

public function lastPayment(): ?Payment
{
    return $this->payments()->latest('id')->first();
}

public function activeItems(): Collection
{
    return $this->items->where('active', true);
}
```
Register the method names as keys and the related controller basenames as values (the relationship names become `last_payment` and `active_items`):
```php
return ['show' => ['lastPayment' => 'payment', 'activeItems' => 'item']];
```

Such a method is only called when it is included (`?include=last_payment,active_items`), once per entry, and its linkage appears only when it is included (like any non-`belongsTo` relation).

### Constraining an included relation (`builder`)

A relation can be declared as a hash with a `builder` closure. The closure receives the relation query before it is loaded, so it can add
eager load clauses or change the scope of the related rows (for example soft deleted or inactive rows):
```php
return ['show' => [
    'posts' => ['controller' => 'post', 'builder' => fn ($query) => $query->withTrashed()->where('published', true)->latest('id')],
    'tags' => 'tag',
]];
```
The closure constrains the related rows only, not the entries which are returned. It is applied to `?include=posts`, to the related endpoint
`GET api/{route}/{id}/posts`, and to every list, show, create and update response which includes the relation. A `builder` isn't allowed on a
`MorphTo` relation or a model method (a `LogicException` is thrown), and must be a closure (an `InvalidArgumentException` otherwise).

- **Linkage.** A resource gets a `relationships` member with resource identifiers (`{"type": "user", "id": "3"}`). A to-one `belongsTo` is
  read from its foreign key (no query, `null` when it is empty). Any other relationship (to-many, has one) gets its linkage only when it is loaded, i.e. included,
  so a list never queries per entry.
- **Include.** `?include=author,tags` loads the relationships and returns their resources once each in the top level `included` array,
  on lists, single entries and the responses of create and update. A name which isn't registered for the operation (and so a nested path like `author.team`)
  answers 400, and a token needs the ability `jsonapi` or `crud:<related basename>:show` for every included resource (403 otherwise).
  Related models stay tenant scoped by their global scope.
- **Sparse fieldsets.** `fields[type]=a,b` limits the attributes and relationships of a resource of that type, also in `included`.
- Writing relationships is unchanged: to-one `author` -> `author_id`, to-many `tags` -> array of ids.
- **Related resource endpoints.** Every relationship registered for `show` also gets a read-only route `GET api/{route}/{id}/{relation}` (named `bl-backpack.api.{basename}.related.{relation}`),
  e.g. `GET api/post/5/tags`. It returns the related resource(s) with the attributes the related controller registered for its `show` operation. A to-one relationship answers a
  single resource (`"data": null` when empty), a to-many one a page (`page[number]`, `page[size]`, `meta` with `total`, `current_page`, `per_page`, `last_page`, `from`, `to`, `links`) ordered by the related key. Sorting and filtering are done on the
  related resource's own list endpoint (e.g. `GET api/tag?filter[post_id]=5`). The route follows the tenant scope of the entry, needs the token ability `jsonapi` or `crud:<related basename>:show` besides the one of the
  controller, honours `'json_api_routes' => 'readonly'` (it is a read) and is dropped with `$excludeApiRoutes = ['related']` (all) or `['related.tags']` (one).
- Not supported: nested includes and the `/relationships/{name}` endpoints.

The OpenAPI document describes the `relationships` of the resource schemas, an `include` parameter and `included` in the responses;
the Postman requests get a (disabled) `include` query parameter.

[Back to the table of contents](../JsonApiOperations.md)
