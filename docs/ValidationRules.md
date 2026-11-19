# Validation rules

bl-backpack registers custom Laravel validation rules in `ValidationHelper` (`src/Baseline/Backpack/Helpers/ValidationHelper.php`). They are registered in `BlBpServiceProvider::addValidators()`, so any validator in the application can use them without extra setup.

Use them in a request's `rules()` method or in a `Validator::make()` call:

```php
public function rules()
{
    return [
        'basename'    => 'required|valid_basename',
        'longitude'   => 'nullable|valid_long',
        'latitude'    => 'nullable|valid_lat',
        'customer_id' => 'required|in_tenant:App\Models\Customer',
        'email'       => 'required|unique_in_tenant:App\Models\Contact,' . $this->route('contact')?->id,
    ];
}
```

## Rule reference

| Rule | Parameters | Passes when |
|------|------------|-------------|
| `valid_basename` | optional dash character (default `-`) | The value is lowercase letters and digits, may contain the dash, is at least 3 characters, and starts and ends with a letter. |
| `valid_long` | none | The value is numeric and between -180 and 180. |
| `valid_lat` | none | The value is numeric and between -90 and 90. |
| `in_tenant` | model class | The referenced record belongs to the current tenant. Blank values pass. |
| `unique_in_tenant` | model class, optional ignore id | No other record of the model in the current tenant has the same value. |
| `unique_in_parent` | parent basename, parent collection relation, optional ignore id | No other child in the route parent's collection has the same value. |
| `in_parent` | parent basename, child collection relation, child attribute | The route parent's child collection contains a record where the attribute equals the value. |
| `value_if` | required value, other field, other value | If the other field equals the other value, this value must equal the required value. Otherwise the rule passes. |

### Details

**`valid_basename`**
Pass a parameter to replace the allowed dash, for example `valid_basename:_`. The default pattern is `^[a-z][a-z0-9-]+[a-z]$`, so single-character values fail.

**`valid_long` / `valid_lat`**
Non-numeric values fail, as do numbers outside the range.

**`in_tenant`**
Checks the record through `TenantHelper::checkCurrentTenantOwns()`. The record's tenant foreign key (`config('tenant.foreign_key')`) must match the current tenant. Pass the fully qualified model class.

**`unique_in_tenant`**
Scopes the uniqueness check to the current tenant's foreign key. Pass the id of the record being edited as the ignore id so updates don't conflict with themselves.

**`unique_in_parent`**
Resolves the parent from the route parameter named by the first parameter (for example `{company}`). On the flat API routes there is no such parameter, so the `<parent>_id` request input is used instead (for example `company_id`). The parent is loaded with `findOrFail()`, so a missing parent returns a 404. The relation method must exist on the parent model.

**`in_parent`**
Uses the same parent resolution as `unique_in_parent`. Requires three parameters.

**`value_if`**
Example: `company_id` must be `1` when `type` is `internal`:

```php
'company_id' => 'value_if:1,type,internal',
```

### Errors

Rules that depend on route or parameter context throw `\Exception` when the setup is wrong, instead of failing validation:

- `in_parent` with fewer than 3 parameters.
- `unique_in_parent` with fewer than 2 parameters.
- `unique_in_tenant` with no model class.
- `in_parent` and `unique_in_parent` when the parent basename has no controller config, or the route has no matching parameter.

### Messages

Each rule is registered with a fallback message in `BlBpServiceProvider::addValidators()`, for example `The :attribute does not exist` for `in_tenant`. `ValidationHelper::addValidator()` looks up a `bl-backpack.validator_{rule}` translation, but it does not currently use the result, so the fallback message is what is passed to `Validator::extend()`. To change a message, pass a custom message in `addValidators()` or override it in your own validator.

## Adding a rule

1. Add a `public static` method to `ValidationHelper` with the signature `($attribute, $value, $parameters)`.
2. Register it in `BlBpServiceProvider::addValidators()` with a fallback message.
3. Document it in the table above.
