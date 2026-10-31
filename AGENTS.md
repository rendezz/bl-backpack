# AGENTS.md

Guidance for AI coding agents working in `baseline/bl-backpack`, a Composer library (PHP 8.4+, Laravel 12+, Backpack CRUD 7) that adds multi-tenancy, nested CRUD routes, JSON:API/Sanctum API support, dashboards, and Artisan generators to Laravel Backpack applications.

## Project layout

- `src/Baseline/Backpack/` - package source, PSR-4 root for `Baseline\Backpack\` (see `composer.json`).
  - `BlBpServiceProvider.php` - registers the package, config, views, routes, and commands.
  - `Commands/` - Artisan commands (`bl-backpack:*`, `tenant:*`).
  - `Operations/` - reusable Backpack operations (`ListOperation`, `CreateOperation`, `DashboardOperation`, ...); `Operations/Hooks/` and `Operations/DashboardComponents/` hold their parts.
  - `Controller/` - base controllers (`BaselineCoreController`, `CrudSecurity`, `ApiAuthController`) and `Controller/JsonApi/`.
  - `Helpers/` - static helper classes (`TenantHelper`, `RouteHelper`, `JsonApiHelper`, `JsonApi/` (JSON:API helpers), `ValidationHelper`, ...).
  - `Middleware/` - `tenant`/global/JSON:API middleware (e.g. `CheckUserAndTenantEnabled`, `GlobalPermission`, `JsonApiNegotiation`).
  - `ApiSpec/` - OpenAPI and Postman generation.
  - `Model/Traits/` - model traits such as `IsTenant`; `Scopes/EnabledTenantScope.php`.
  - `Auth/BackpackSanctumGuard.php` - the `bl-backpack` auth driver.
  - `Requests/`, `Responses/`, `Transformers/` - request, response, and Fractal transformer classes.
  - `Build/CreateTool.php` - renders generated files (migration, model, transformer, controller, request) from the `bl-backpack::` Blade views via `writeViewToFile()`.
- `src/app/`, `src/config/`, `src/routes/`, `src/views/`, `src/lang/`, `src/migrations/`, `src/public/` - resources published/loaded by the service provider (Backpack views, routes, config, migrations, frontend assets).
- `Templates/views/*.blade.php` - the Blade templates that `Build/CreateTool.php` renders for the `bl-backpack:create_*` generators. Edit these to change generated output. `Templates/TemplateCrudController.php`, `TemplateCrudRequest.php`, and `TemplateModel.php` are reference examples.
- `docs/` - feature guides. `docs/JsonApiOperations/` covers API topics; `docs/examples/` has example controller and operation code.
- `tools/` - maintenance scripts (`dev_run_composer.sh` runs Composer in Docker, `sync_to_deployment.sh` / `sync_from_deployment.sh` rsync the package to and from a deployed app's `vendor/baseline/bl-backpack`, `create_and_push_next_tag.sh` tags releases).
- `vendor/` - Composer dependencies. Do not edit.

## Conventions

- Namespace is `Baseline\Backpack\...` mapped to `src/Baseline/Backpack/`. Keep file paths and namespaces in sync.
- Artisan command signatures are defined as `protected $signature` in `Commands/`. Names use either `bl-backpack:` (e.g. `bl-backpack:create_mvc`, `bl-backpack:api_spec`, `bl-backpack:api_audit`) or the `tenant:` prefix (`tenant:add`, `tenant:add_user`). Check `php artisan help <command>` for arguments before changing them.
- Tenant-owned models use `Baseline\Backpack\Model\Traits\IsTenant`. The tenant foreign key name and tenant model come from `config/tenant.php`; do not hardcode `tenant_id` or `App\Models\Tenant`.
- Controllers opt into the API with `'json_api_routes' => true` in `$crud_config`. API exposure is default deny: each operation registers its attributes in `setup{Operation}Defaults()` via `registerApiAttributes()` and relationships via `registerApiRelationships()`. Use `protected $excludeApiRoutes` to remove specific routes.
- Relationships are registered in `setup{Operation}Defaults()` with `$this->registerApiRelationships('show', ['author' => 'user', 'tags' => 'tag'])`. The key is the Eloquent relation method on the model (must be `BelongsTo`, `HasOne`, `HasMany`, `BelongsToMany`, etc., not `MorphTo`); the value is the basename of the related controller, which must have `'json_api_routes' => true`. Registration is validated in `JsonApiSupport::jsonApiRelationshipDescriptors()` and `jsonApiRelatedConfig()`, which throw `LogicException` on a bad relation or unknown controller. Only registered relationships can be included via `?include=`; nested includes are not supported. See `docs/JsonApiOperations/Relationships.md`.
- Generated code is a starting point for application code; the templates in `Templates/` define its shape.

## Workflow

- Unit tests live in `tests/` (PHPUnit + Orchestra Testbench). Run them in Docker with `tools/dev_run_tests.sh [--rebuild] [phpunit args]` (builds `tools/Dockerfile.tests` on first run), or locally with `composer install && composer test` (needs the `mbstring`, `dom`/`xml` and `pdo_sqlite` PHP extensions). They cover the JSON:API request helper and rule schema only; the HTTP/CRUD/OAuth feature tests are not written yet, so verify other changes by reading the affected code paths and, where possible, running the relevant `php artisan` command in a Laravel app that requires this package. There is no linter config.
- Install dependencies with `composer install`. If Composer is not installed locally, use `tools/dev_run_composer.sh install` (Docker).
- To test changes in a consuming application, edit this repository, then run `tools/sync_to_deployment.sh <app_path> [dry-run]` to copy into the app's `vendor/baseline/bl-backpack`. Use `tools/sync_from_deployment.sh` to pull back edits made in the deployment. Both exclude `vendor`, `.git`, and `composer.lock`.
- Releases are tagged with `tools/create_and_push_next_tag.sh`, which bumps the minor version of the latest git tag and pushes it.
- Do not edit `vendor/` or commit `composer.lock` changes (`composer.lock` is git-ignored).

## Documentation

- The README is the entry point; detailed topics belong in `docs/`. Link to the relevant doc instead of duplicating it. For example, API authentication is in `docs/JsonApiOperations/Authentication.md` and dashboards are in `docs/DashboardOperation.md`.
- When changing the JSON:API surface or generator commands, update the matching file in `docs/` and the README section.



