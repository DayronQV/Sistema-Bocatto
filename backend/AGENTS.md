<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.4. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `php artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>

## Project layout and development

- Laravel is the REST API in `backend/`; React is a separate application in `../frontend/`.
- Read `../README.md` and `../Docs/ARCHITECTURE.md` for the approved setup. Do not introduce Inertia, Breeze or Livewire.
- Run Docker Compose commands from the repository root with `-f compose.dev.yaml` (the development stack); `compose.yaml` is the hardened deployment. PHP/Composer run in `app`; Node/NPM run in `vite`.
- Use `docker compose -f compose.dev.yaml exec -T app php artisan test --compact` for backend tests and `docker compose -f compose.dev.yaml run --rm --no-deps vite npm run build` for the frontend build.
- Authentication uses Laravel Sanctum Bearer tokens (stateless API: no sessions, no cookies, no CSRF; `sanctum.guard` is empty). Each token (`App\Models\PersonalAccessToken`) stores the account `tenant_id` and `auth_version`; `ResolveTenant` (subdomain) or `ResolveCentralTenant` (central domain, from the token) sets the `TenantContext` BEFORE `auth:sanctum`, because the account is looked up inside its tenant. Tokens expire (`config/sanctum.php`), are deleted on logout and are revoked when role, email, status or password change. `/api/status` and `/api/tenant` remain public. `account.active` validates tenant, active state and `auth_version`; `role` and `UserPolicy` enforce server permissions. BOCATTO is the platform name (slug `bocatto` is reserved in `config/tenancy.php`); `DatabaseSeeder` seeds the superadministrator and, only in the local environment, the demo business «Fast Food» (`FastFoodSeeder`: logo, admin account, catalog, demo cards); no other businesses, accounts or catalogs are seeded. Sample product images live in `database/seeders/assets/bocatto/`. Business registration is never public: only a platform superadministrator (`platform_admins` table, `platform` guard, `platform.admin` middleware, routes under `/api/platform/*` on the central domain) registers, edits, suspends and reactivates businesses and uploads their logos; the superadministrator belongs to no tenant and must never be given a tenant context or a `User` row. Users can change only their own password, confirming the current one. Administrative password resets, public recovery and email brokers are outside scope.
- Business models must use `BelongsToTenant` (`User` already does). `TenantBuilder` scopes Eloquent reads and validates writes using the scoped `TenantContext`. Never use raw SQL/query builders or remove the tenant filter in business operations. Seeders, factories and jobs must explicitly establish a tenant with `TenantContext::run($tenant, $callback)`. `Tenant` is the unscoped central registry used to resolve hosts. Keep tenant resolution before authentication and route model binding (see the middleware priority list in `bootstrap/app.php`). Increment `auth_version` and delete/rotate tokens (`AccessTokens::rotate`) when revoking account access; never accept tenant or privileged roles from public input.
- Authenticated roles are `admin`, `dispatcher` and `customer`. The administrator-only `/api/users` endpoints manage personnel with role `admin` or `dispatcher`; clients register separately. Public signup and own-profile requests cannot assign roles. Personnel changes lock the tenant before rechecking the administrator's current role, active state and auth version. An administrator cannot edit their own account through this module; own details use the profile endpoints. Role, email and state changes revoke previous access. Dispatcher order operations belong to F07.
- Catalog categories, products, detail and image endpoints require an active tenant account. Cart and purchase endpoints additionally require role `customer`. There is no anonymous catalog or guest-cart workflow. ShoppingCart always resolves the authenticated customer's single cart; no cart cookie, transfer, merge or choice endpoint is supported. Preserve the account's cart across logout and login. Catalog images may use private ETag revalidation only after authentication and visibility checks.
