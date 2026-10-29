# Relationships

Like attributes, the relationships of a response are default deny: an operation exposes only the relationships it registers
with `registerApiRelationships()`, next to `registerApiAttributes()`. The key is the relation method on the model, the value is the
basename of the controller of the related resource:
```php
$this->registerApiRelationships('show', ['author' => 'user', 'tags' => 'tag']);
```
The related controller must have opted in (`'json_api_routes' => true`) and the attributes of an included resource are what that
controller registered for its `show` operation (the same sensitive attribute checks apply). A relation which is not a supported Eloquent
relation (or a morph to) or a related controller which can't be found throws a `LogicException`.

### Model methods which are not relations

A model method which returns a single model or a list of models of another type (not an Eloquent relation) can be registered the same way.
The method must declare its return type: a model class (single entry) or `array`, `iterable` or a `Collection` (list). Without a declared
return type the method is called to find out whether it is a relation, and a non-relation throws a `LogicException` asking for the return type.
Such a method is only called when it is included (`?include=`), once per entry, and its linkage appears only when it is included (like any non-`belongsTo` relation).

- **Linkage.** A resource gets a `relationships` member with resource identifiers (`{"type": "user", "id": "3"}`). A to-one `belongsTo` is
  read from its foreign key (no query, `null` when it is empty). Any other relationship (to-many, has one) gets its linkage only when it is loaded, i.e. included,
  so a list never queries per entry.
- **Include.** `?include=author,tags` loads the relationships and returns their resources once each in the top level `included` array,
  on lists, single entries and the responses of create and update. A name which isn't registered for the operation (and so a nested path like `author.team`)
  answers 400, and a token needs the ability `jsonapi` or `crud:<related basename>:show` for every included resource (403 otherwise).
  Related models stay tenant scoped by their global scope.
- **Sparse fieldsets.** `fields[type]=a,b` limits the attributes and relationships of a resource of that type, also in `included`.
- Writing relationships is unchanged: to-one `author` -> `author_id`, to-many `tags` -> array of ids.
- Not supported: nested includes and the `/relationships/{name}` endpoints.

The OpenAPI document describes the `relationships` of the resource schemas, an `include` parameter and `included` in the responses;
the Postman requests get a (disabled) `include` query parameter.

[Back to the table of contents](../JsonApiOperations.md)
