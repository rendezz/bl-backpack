# Authentication (Sanctum)

`backpack_user()` resolves the `backpack` guard, so making that guard accept Sanctum tokens makes the whole
package (access checks, tenant scoping, enabled checks) work for API clients unchanged.

**The `backpack` guard in `config/auth.php` must be changed to the `bl-backpack` driver.** Without this change the guard
only reads the session, so bearer tokens are never accepted and API requests fail with a 401, even when Sanctum is set up.
Both session (browser) and bearer token (API) authentication then work through the same guard.

1. `composer require laravel/sanctum`, publish and run its migration, add `HasApiTokens` to the user model.
2. **Modify the `backpack` guard** in `config/auth.php` to use the package driver (session first, then `Authorization: Bearer`):
   ```php
   'guards' => ['backpack' => ['driver' => 'bl-backpack', 'provider' => 'users']],
   ```
3. Issue tokens: `$user->createToken('client', ['jsonapi'])->plainTextToken`.

Token requests: no session is used; the tenant is always the token owner's tenant; CSRF is skipped for
bearer requests only (the CSRF middleware in the `web` group is wrapped by `CsrfUnlessBearer`); missing/invalid
tokens give a JSON:API 401, disabled users/tenants a 403.
Abilities: `jsonapi` (everything), or `crud:<basename>:<operation>` (e.g. `crud:invoice:list`); the `global`
ability is additionally required on the global base route. Browser sessions are unaffected.

## Who am I: `GET /userinfo`
The auth routes include `userinfo` (`{prefix}/{auth_route_group}/userinfo`, default `api/bl-backpack/v1/auth/userinfo`).
With a bearer token it returns `sub` (the user id) plus the values registered with `registerAuthAttributes()`; 401 if the
token is invalid or expired, 403 if the user is disabled. The OAuth server exposes the same claims at `/oauth/userinfo`.

## Custom values in login/refresh responses
Register a closure (e.g. in a service provider's `boot()`); the array it returns is merged into the `login` and
`refresh` responses, and into the `userinfo` responses. `$context` is `'login'`, `'refresh'` or `'userinfo'`. Several closures can be registered (later ones win on
key clashes); the token key (`bl-backpack.api.token_key`, default `token`), `token_type` and `expires_at` cannot be overridden.
The name of the key holding the bearer token in the `login` and `refresh` responses is set with `bl-backpack.api.token_key`
(default `token`); the generated OpenAPI and Postman specs follow it.

The second argument is **required**: an example of the returned array. The spec builder (`bl-backpack:api_spec`) uses
it to document the `login` and `refresh` responses (OpenAPI schema and example, Postman saved response).
```php
ApiAuthController::registerAuthAttributes(
    function ($user, Request $request, string $context): array {
        return ['user' => ['id' => $user->id, 'name' => $user->name], 'tenant_id' => $user->tenant_id];
    },
    ['user' => ['id' => 1, 'name' => 'Jane Doe'], 'tenant_id' => 3]
);
```

[Back to the table of contents](../JsonApiOperations.md)
