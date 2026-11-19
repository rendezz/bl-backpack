# Multi-tenancy: tenant models and nested CRUD security

This document explains how to make a model belong to a tenant, and how CRUD access is checked on nested routes (e.g. `/admin/tenant/{tenant}/product/{product}/...`).

## Configuration

`src/config/tenant.php`:

| Key | Default | Purpose |
|-----|---------|---------|
| `model` | `App\Models\Tenant` | The tenant class. |
| `relation` | `tenant` | Name of the `belongsTo` relation added to tenant-owned models. |
| `foreign_key` | `tenant_id` | Column every tenant-owned table uses to point at its tenant. |
| `super_tenant` | `env('SUPER_TENANT', 1)` | The one tenant allowed into the global area. |
| `global_baseroute` | `global` | URL prefix for the super-tenant area. |

## 1. Making a model belong to a tenant

1. **Add the column** to the table, referencing the tenant table:

   ```php
   $table->foreignId('tenant_id')->constrained('tenant');
   ```

2. **Use the `IsTenant` trait** on the model:

   ```php
   use Baseline\Backpack\Model\Traits\IsTenant;

   class Product extends Model
   {
       use IsTenant;
   }
   ```

   If the model also needs encryption, use `Baseline\Backpack\Model\Traits\IsTenantAndEncryptable` instead (it wraps `IsTenant::getAttribute`).

   `IsTenant` does four things:
   - **Fillable:** adds `tenant_id` to `$fillable` in the constructor.
   - **Relation:** adds a `tenant` `belongsTo` relation (`config('tenant.relation')`) via a `Builder` macro and `getAttribute`.
   - **Global scope (`tenant`):** on tenant routes, for authenticated users, restricts every query to `where tenant_id = <current tenant>`.
   - **Scope skip:** the scope is skipped when the model sets `is_non_tenant`.

3. **Opt out for shared data** (rare). Models that must not be scoped set:

   ```php
   public $is_non_tenant = true;
   ```

   The global scope, `limitSearchAndEntries` and `CrudSecurity` all skip these models. Use this only for genuinely shared reference data.

4. **Create records with the tenant set.** Do not rely on the request. Use one of:
   - Backpack create/update: `BaselineCoreController::parentInput()` merges `tenant_id => TenantHelper::currentTenantId()` (except for the super tenant on the global area).
   - Manual code: `TenantHelper::newOwnedObject(Product::class)` or `TenantHelper::ownedObjectsQuery(Product::class)`.
   - JSON:API: `JsonApi/TenantAdapter.php` sets the tenant id on the object.

### How the current tenant is resolved

`TenantHelper::currentTenantId()`:
- Token-authenticated requests (`BackpackSanctumGuard::viaToken()`) use the token owner's `tenant_id`.
- Otherwise it uses the `tenant_id` session value, set at login (`Listeners/Login.php`).
- Failing that, it uses the logged-in user's `tenant_id`.

The global scope only runs when the current route has the `tenant` middleware. It does not run in queues or console commands unless you add the scope explicitly. Use `TenantHelper::ownedObjectsQuery()` there.

## 2. Setting up a tenant-owned CRUD controller

Controllers declare their model and route in `$crud_config`. `App\Http\Controllers\Admin\TenantController` is an example:

```php
public static $crud_config = [
    'model' => 'App\Models\Tenant',
    'entity_name_strings' => ['company', 'companies'],
    'basename' => 'tenant',
    'icon' => 'la-cog',
    'json_api_routes' => true,   // optional
    'mcp_tools' => true,         // optional
];
```

Then call `$this->setupController()` in `setup()`. That method:
- sets `basename`, `model`, `global_access` and the route,
- applies `map_parents` and `ignore_parents`,
- calls `ControllerHelper::limitSearchAndEntries()` (see section 3).

Routes come from `routes/backpack/custom.php`. Admin routes sit in a group with the `tenant` middleware. Global routes sit in a group with `global_permission` instead. The tenant middleware stack (`CheckUserAndTenantEnabled`) is registered in `BlBpServiceProvider::$tenant_middleware`.

## 3. Nested routes

### Declaring a child

Set `parent` in the child's `$crud_config`. The parent must have its own controller config:

```php
// ProductController
public static $crud_config = [
    'model' => 'App\Models\Product',
    'basename' => 'product',
    'entity_name_strings' => ['product', 'products'],
    'parent' => 'tenant',   // nests under /tenant/{tenant}/product
];
```

`ControllerHelper::getControllerConfigs()` builds the route from the parent chain. For example, `tenant/{tenant}/product/{product}/variant` is produced for a `variant` controller whose parent is `product`, whose parent is `tenant`. `Route::crud()` then registers the routes.

Each route parameter name is the parent's basename. The URL therefore carries the full ownership chain.

### What is checked on every operation

Every operation (`list`, `show`, `create`, `update`, `delete`, `reorder`, `fetch`, and so on) calls `checkAccessOrFail()` from `Controller/CrudSecurity.php`. It runs these checks in order:

1. **User exists.** Otherwise 403.
2. **Token ability** (token requests only). The token needs `jsonapi` or `crud:{basename}:{operation}`. Global paths also need `global`.
3. **User belongs to the session tenant.** `user.tenant_id == currentTenantId()`. Otherwise 403.
4. **Tenant is valid and enabled.** `TenantHelper::isValidTenant()`. Otherwise 403.
5. **Global area.** Paths under `global/` require `amISuperTenant()`. Otherwise 403.
6. **Each route parameter matches a known controller basename**, checked left to right:
   - **Tenant parameter:** the value must equal the current tenant id (outside the global area), and the tenant must exist. Otherwise 403.
   - **Other parameters:**
     - Skip if the model is `is_non_tenant`.
     - Look up the record by `id`, constrained by the previously checked parents (`securityWheres`). Not found gives 404.
     - Call `TenantHelper::checkCurrentTenantOwns($id, $model)`, which compares the record's `tenant_id` with the current tenant. Mismatch gives 403 and logs a possible hack attempt.
   - Any unexpected exception is converted to 403.

Because each parameter is checked against the previous ones, a URL such as `/tenant/1/product/99/variant/5` only passes if product 99 belongs to tenant 1 and variant 5 belongs to product 99.

### Query-level scoping

Checking the URL is not enough. `ControllerHelper::limitSearchAndEntries()` adds a `where` clause for every route parameter, so list and detail queries only return rows under that chain:

- `product_id = {product}` and `tenant_id = {tenant}` (from the global scope and parent constraints).
- Parameters listed in `ignore_parents` are not added.
- Parameters listed in `map_parents` use the alternate column.

Customise this per controller in `setup()`:

```php
// no clause for the 'tenant' parameter on this controller
$this->ignoreParentsWithEntries($this, 'tenant');

// the 'product' parameter filters on 'parent_product_id' instead of 'product_id'
$this->mapParentToAlternateId($this, 'product', 'parent_product');
```

If a model uses neither `IsTenant` nor `is_non_tenant`, a warning is logged: "does not use the IsTenant trait... potential security risk". Treat that warning as a bug.

### Writes on nested routes

The JSON:API routes are not nested (`api/{basename}`): there are no URL parents to check or merge, only the tenant is enforced by the global scope and `parentInput()`. The client sends the parent foreign key as an attribute, which must be validated (`in_tenant`, `in_parent`).

- **Create/store:** `storeEntry()` runs `checkAccessOrFail()` and then `mergeParents()`. `parentInput()` merges `tenant_id` and every parent `<basename>_id` from the URL, so the client cannot choose the owner. The exception is `tenant` itself, which skips the check because it is not tenant-owned.
- **Update/delete:** the record is loaded through the scoped query, so a record outside the chain is treated as not found.
- **Hidden fields:** `addParentFields()` adds hidden `tenant_id` and parent fields to the form.

### Validation rules

Use these rules in `FormRequest`s or `setValidation` rules. They check tenant and parent ownership in validation:

| Rule | Checks |
|------|--------|
| `in_tenant:<Model>` | The submitted id belongs to the current tenant. Blank values pass. |
| `in_parent:<parent>,<collection>,<field>` | The value exists in the route parent's `<collection>` relation. |
| `unique_in_tenant:<Model>,<ignoreId>` | No other row in the tenant has this value. |
| `unique_in_parent:<parent>,<collection>,<ignoreId>` | No other child under the route parent has this value. |

Example:

```php
'category_id' => ['required', 'in_tenant:App\Models\Category'],
'name'        => ['required', 'unique_in_parent:product,variants,' . $this->route('variant')],
```

## 4. Checklist for a new tenant-owned nested resource

1. Migration: `tenant_id` foreign key, plus `parent_id` if it is nested.
2. Model: `use IsTenant;`. Parent relations defined.
3. Controller: `$crud_config` with `basename`, `model`, `entity_name_strings`, and `parent` if nested. Call `setupController()` in `setup()`.
4. Validation: `in_tenant` and `in_parent` on submitted ids.
5. Test that:
   - a user of tenant A gets 403 or 404 on tenant B's URLs,
   - a child id under the wrong parent gets 404,
   - `tenant_id` and parent ids cannot be set from the request body.
