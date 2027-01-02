# Changelog

## [Unreleased](https://github.com/Refactor-Circus/Keystone/compare/v4.0.1...HEAD)

### Added

- `Contracts\ActionFailedEvent`, for the event an action fires when it throws after its starting event. It carries the exception, is dispatched at once rather than after commit, and the exception still reaches the caller. Dispatch it with `Events\DispatchesFailure`, which reports a listener's own exception instead of letting it hide the action's. `Arch::actionEventGaps($globs, failed: true)` also lists the actions without one; without the argument it checks what it did before.
- Package features behind [Laravel Pennant](https://laravel.com/docs/pennant) flags, with config as the fallback. A package declares one with `Package::feature($name, config:, default:)` and asks with `Package::active($name)` or `activeFor($name, $user)`. With Pennant installed the flag `{key}.{name}` decides, starting at the config value; without it the config switch does. `Features\Features` holds the mechanism, including `registers()` and `guard()` for routes, and `loadFeatureRoutesFrom()` loads API routes behind one of the package's own features. A feature declared with `everyone: true` never differs per user, and its routes check it before any other middleware. Each package declares its own flags: Keystone defines none for it. Pennant stays optional. See "Features" in the README.
- `loadApiRoutesFrom()` and `registerMcpServer()` ask the package's `api` and `mcp` features when it declares them. A package that does not keeps its config switches, as before. `Package::declares()` says whether it has a feature.

### Changed

- With Pennant installed, the routes of a declared feature are always registered, and answer 404 while the flag is off. A flag starts at `routes.enabled` or `mcp.web.enabled`, so nothing opens or closes on upgrade, but once Pennant has stored it, change the flag and not the config. Run Pennant's migration and rebuild the route cache when upgrading such a package. Without Pennant nothing changes.
- `dev-main` is now aliased to `4.1.x-dev`, so packages can require `^4.1` while developing against `main`.

## [v4.0.1](https://github.com/Refactor-Circus/Keystone/compare/v4.0.0...v4.0.1) - 2026-12-30

Released as v4.0.1, a patch release with no change for consumers.

### Changed

- Development tooling: the agent workflow plugin and its shared standards package are no longer dev dependencies (`require-dev`, the Composer repositories and plugins, CI, `.gitignore` and the agent hooks), and `AGENTS.md` points only at the package's own standards in `docs/agent/`.
- The old agent spec records under `docs/agent/specs/` are removed; git history keeps them.

## [v4.0.0](https://github.com/Refactor-Circus/Keystone/compare/v3.0.3...v4.0.0) - 2026-12-21

Released as v4.0.0, a major release: packages own their MCP tools. See [UPGRADE.md](UPGRADE.md).

### Breaking

- `Mcp\McpHooks::tools()` and `Mcp\McpHooks::toolsFor()` are removed, with no replacement: no package can add tools to another package's MCP server. `Mcp\Server::createContext()` no longer merges hook tools in (or reports hook tool name clashes); a server serves exactly the tools it declares. A sibling's tool reaches a server only when the package that owns it declares it. The `instructions()` and `description()` hooks are unchanged.

### Changed

- `Auth\Authorizer`, `Package::authorizes()`, `Package::authorization()` and the README's "Authorization switch" say plainly that turning authorization off does not make a surface safe for guests: `Authorizer::authenticated()` is then true for anyone, guests included, and the route middleware is the only authentication. Behaviour is unchanged.
- `Testing\McpTools` no longer describes calling tools other packages add; it still takes a tool instance.
- The test base calls `Http::preventStrayRequests()`.
- `dev-main` is now aliased to `4.0.x-dev`, so the suite's `^4.0` constraints resolve `main`.

### Fixed

- `Testing\StructuredSchema` and `Testing\McpTools::call()` judge a tool's structured content as the client receives it (its JSON form), so a keyed map emitted as `(object) $map`, `stdClass`, `ArrayObject` or a `JsonSerializable` - empty (`{}`) or not - matches an `object` field instead of failing with "expected object, got stdClass". Lists still match `array`, and a JSON object where a list is declared now fails, on the tool-search path too, which used to flatten `{}` to `[]` (in the check and in the JSON text it adds back). An empty PHP array still passes as an object. Messages name a JSON object `object`, and a schema failure lists its violations. `McpTools::call()` also fails a tool whose structured content is not a JSON object, as the MCP tools spec requires. See "Keyed maps" in the README.

## [v3.0.3](https://github.com/Refactor-Circus/Keystone/compare/v3.0.2...v3.0.3) - 2026-12-10

### Changed

- Require `laravel/mcp` `^1.3`, up from its earlier minimum: past both fixed advisories (the OAuth redirect, fixed in 1.0.1, and the client redirect SSRF, fixed in 1.2.1).

### Fixed

- Composer no longer ignores `PKSA-4hy6-m98j-dz9f`, `PKSA-8qx3-n5y5-vvnd`, `PKSA-88pq-9bwm-q4nh`: Packagist has corrected those advisories' version ranges, so the ignore entries are no longer needed.

## [v3.0.2](https://github.com/Refactor-Circus/Keystone/compare/v3.0.1...v3.0.2) - 2026-12-10

### Changed

- Require Laravel `^13.46` (`laravel/framework`), up from `^13.35`.

### Fixed

- Composer could not install any Laravel 13 release: Packagist lists two advisories, `PKSA-4hy6-m98j-dz9f` and `PKSA-8qx3-n5y5-vvnd`, with version ranges that match every later release. `composer.json` now ignores those two IDs; the issues they describe were fixed in Laravel 13.27.0 and 12.1.1.

## [v3.0.1](https://github.com/Refactor-Circus/Keystone/compare/v3.0.0...v3.0.1) - 2026-12-09

### Breaking

- Keystone requires `laravel/passport` `^13.12`: the suite supports Passport (OAuth) only.
- `Surface` names a package's JSON API `api`, not `http`, and tells browsers from API clients: a `{key}.*` route called by a user Passport signed in from its `CreateFreshApiToken` cookie (a `TransientToken`) is `web`; one called with a Passport access token, or by a guest, is `api`. A surface entered with `using()` or `enter()`, or named for a route prefix with `route()`, still wins.

## [v3.0.0](https://github.com/Refactor-Circus/Keystone/compare/v2.1.0...v3.0.0) - 2026-12-09

Released as v3.0.0, a major release: Keystone keeps only generic helpers and names no suite package. Keen v3 and Cortex v3 take over the removed features; every other suite package stays on `^2.1` until its own migration. See [UPGRADE.md](UPGRADE.md).

### Breaking

- Audit and history move to Keen v3. Removed: `Audit\AuditHooks`, `Audit\History`, `Audit\NullAuditTrail`, `Audit\Contracts\AuditTrail`, `Audit\Contracts\Auditable`, `Audit\Data\AuditEntry`, `Audit\Data\AuditFilter`, `Audit\Data\AuditPage`, `Contracts\UnauditedActionEvent`, `Http\Controllers\HistoryController`, `Http\Requests\ListHistoryRequest`, `Mcp\Requests\ListHistoryMcpRequest` and `Mcp\Tools\ListHistoryTool`.
- `Package::audits()`, `Package::authorizeHistory()`, `decidesHistory()` and `allowsHistory()` are removed, and so is the history rule `Package` held. A package registers its history rule with Keen v3.
- `PackageServiceProvider::loadHistoryRoutes()` and `Mcp\Server::withoutHistory()` are removed; `Mcp\Server::createContext()` no longer filters a history tool out.
- The Cortex integration moves to Cortex v3: `Cortex\CortexIntegration` and `PackageServiceProvider::registerCortex()` are removed, and `Mcp\Server`, `Mcp\Tool` and `Mcp\Requests\Request` no longer look Cortex up. Instruction and description overrides come through `Mcp\McpHooks`.
- `KeystoneServiceProvider` no longer binds `Audit\AuditHooks` or `Audit\Contracts\AuditTrail` (to `NullAuditTrail`).
- `ConfigShape::SECTIONS` is `['routes', 'mcp', 'authorization', 'abilities', 'policies']`: `Testing\ConfigShape` no longer checks the `audit` and `cortex` sections or their `enabled` defaults, and ignores them when present.
- `laravel/ai` leaves `require-dev` and `suggest`, and `phpstan.neon.dist` drops its Cortex ignore. `dev-main` is now aliased to `3.0.x-dev`, so the suite's `^2.1` constraints no longer resolve `main`.
- `Mcp\Requests\Request::persist()` runs its action as `Surface::entered() ?? 'mcp'`: an MCP request made inside a caller's `Surface::using()` or after `Surface::enter()` now records that surface instead of `mcp`. Outside one it still records `mcp`.
- `loadApiRoutesFrom()` uses a package's `routes.middleware` only when it is a list of strings; any other value (a single string, a keyed array) now falls back to `api`, `auth:api` instead of being cast to an array.

### Added

- `Mcp\McpHooks`, a shared instance other packages fill from `boot()`: `tools()` adds tools (class strings or `Tool` instances) to every package's MCP server, inside its `ToolSearch` group when it has one; `instructions()` and `description()` replace a server's instructions and a tool's description with the first non-null answer. A hook tool whose name is taken is skipped and reported, a callback that throws is reported and the declared value served, and a server or tool no package owns never asks the callbacks. `toolsFor()`, `instructionsFor()` and `descriptionFor()` read them.
- `Surface::entered()`: the innermost surface entered with `enter()` or `using()`, or null.
- `Package::routePrefix()` (`routes.prefix`, else the key), `Package::routeMiddleware()` (`routes.middleware` when it is a list of strings, else `api`, `auth:api`) and `Package::tools()` (the package server's `TOOLS`, else `[]`).
- `Support\ServiceProvider::loadApiRoutesFrom(string|Closure $routes, ?Package $package = null)`: loads into another package's API group (its prefix, middleware and `{key}.` name prefix) when given one, and nothing while that package's routes are off or cached. Without one it loads into the provider's own package, as before.
- `PackageRegistry::each()`: calls back for every registered package, then for each package registered later under a new key.
- `Testing\McpTools::call()` takes a tool instance as well as a class string, on plain and tool search servers, with the output schema still checked.

## [v2.1.0](https://github.com/Refactor-Circus/Keystone/compare/v2.0.0...v2.1.0) - 2026-12-09

Released as v2.1.0 with the rest of the suite, to match Atrium 2.1. Every package's config now shares one pattern, on by default.

### Breaking

- Routes and web MCP are on when a package's config leaves `routes.enabled` or `mcp.web.enabled` out; they were off unless the key was exactly `true`. Local MCP stays off when `mcp.local.enabled` is absent. A missing `routes.middleware` or `mcp.web.middleware` now falls back to `api`, `auth:api` (routes fell back to `api` alone, web MCP to none).
- Authorization is on when a package's config says nothing: `Package::$authorization`, the fallback set with `Package::authorization()`, now defaults to `true`. A package that relied on it being off passes `->authorization(false)` or sets `authorization.enabled` to false.
- The authorization switch moves to `authorization.enabled`. A plain `'authorization' => bool` from a config published under v2.0 is still read.
- Switches are read as booleans, so env strings such as `"false"` and `"0"` turn them off; before, only `true` turned routes and MCP on.
- `Auth\Authorizer`'s constructor no longer takes the config repository; build it with `Authorizer::for($package)`.

### Added

- `Package::authorizes()` and `PackageServiceProvider::authorizes()`: whether the package checks its policies and abilities, from `authorization.enabled` (or a legacy bool), on by default. `Authorizer::enabled()` asks it.
- `Package::flag($path, $default)`: a boolean switch under the package's config, cast from env strings, with a hard default. Keystone reads `routes.enabled`, `mcp.web.enabled`, `mcp.local.enabled`, `audit.enabled` and `cortex.enabled` through it.
- `Testing\ConfigShape::assertFollowsSuitePattern($key, $pathOrArray)` and `violations()`: a package's config has the shared sections (`routes`, `mcp.web`, `mcp.local`, `authorization`, `abilities`, `policies`, `audit`, `cortex`) in that order, with routes, web MCP, authorization, audit and Cortex on by default, local MCP on only while `APP_ENV` is `local`, the MCP route `mcp/{key}` and handle `{key}`, and `auth:api` on routes and web MCP.

### Upgrade

Republish each package's config, or edit the published one: move `'authorization' => bool` to `'authorization' => ['enabled' => bool]`, and set `routes.enabled` or `mcp.web.enabled` to false where the API or web MCP should stay off.

- `dev-main` is now aliased to `2.1.x-dev`, so the suite's `^2.1` constraints resolve `main`.

## [v2.0.0](https://github.com/Refactor-Circus/Keystone/compare/v0.1.1...v2.0.0) - 2026-11-28

### Breaking

Released as v2.0.0, matching the rest of the suite: Keystone no longer names Atrium. Atrium hosts the suite's front ends and registers each package's UI itself.

- `PackageServiceProvider::registerAtriumPlugin()` is removed. Atrium registers package UIs itself; drop the call from your provider's `boot()`.
- The `{key}.ui.enabled` convention ends: Keystone no longer reads `ui.enabled`, so drop the `ui` key from your package config.
- `Surface` has no built-in `atrium.` route prefix. Calls through `atrium.*` routes are no longer recorded as `atrium` but resolve like any other route name (`http` if a package registered the `atrium` key, else `code`, or `cli` in the console) unless the host names the surface itself with `Surface::route('atrium.', 'atrium')`.
- Any package that still calls `registerAtriumPlugin()` stays on Keystone `^0.1` (v0.1.1) until it migrates. `dev-main` is now aliased to `2.0.x-dev`, so `^0.1` constraints never resolve `main`.

### Added

- An authorization contract packages ask instead of naming each other, under `RefactorCircus\Keystone\Authorization`: `Contracts\Permissions` (`allows()`, `scopesWith()`, `abilities()`, `isSuperAdmin()`, `forget()`, `SUPER_ADMIN`), `Contracts\Roles` (`available()`, `exists()`, `assign()`, `revoke()`, `revokeEverywhere()`, `of()`, `holders()`) and `Contracts\Scope` (`parentScope()`, `grantsByItself()`) for the models permissions are scoped to, walked with `ScopeChain::of()`.
- Defaults bound with `singletonIf()`: `Permissions` is `GatePermissions`, which asks the host's Gate (abilities defined with `Gate::define()`, guests refused unless the gate accepts them) after a `Scope` chain's own rules, and guards against a `Gate::before()` callback asking it again; `Roles` is `NullRoles`, which stores nothing. A role store overrides them with `singleton()` or `scoped()` in its `register()`, in either provider order, and a decorator added with `extend()` survives the rebind.
- `Abilities`: a registry packages fill from `boot()` with `define($ability, $description, $grantTo)`, read with `has()` and `all()`.
- `Authorizer::allows()`: whether `$user` may use a named ability in `$scope`, answered by the bound `Permissions`, true while the package's `authorization` is off. `Policy::allowsAbility()` lets a policy ask the contract, guests included. `Authorizer::can()` and `Policy::allowsOn()` are unchanged.
- `Testing\FakePermissions` and `Testing\FakeRoles`: in-memory implementations for package test suites, bound with `install()`, with `grant()`, `superAdmin()` and `define()`; they honour scope parents and `grantsByItself()` and work together in either install order.

## [v0.1.1](https://github.com/Refactor-Circus/Keystone/compare/v0.1.0...v0.1.1) - 2026-11-10

### Added

- `Database\Tables` gives a package its own database connection: `Tables::connection()` reads `{key}.database.connection` (null, the default, means the app's default connection; override the key with `CONNECTION`), `Tables::db()` is that connection for raw queries and transactions, and `Tables::qualified('dashboards')` is the `{connection}.{table}` name `exists`/`unique` rules expect. Models return `Tables::connection()` from `getConnectionName()` and migrations from `getConnection()`.
- `Testing\Arch::defaultConnectionUses()`: files that reach the app's default connection through the `DB` facade or an injected `ConnectionInterface`/`DatabaseManager`/`ConnectionResolverInterface` instead of `Tables::db()`.

## [v0.1.0](https://github.com/Refactor-Circus/Keystone/commits/v0.1.0) - 2026-10-30

### Breaking

- Renamed Foundation to Keystone and moved to the Refactor Circus organisation: the package is now `refactor-circus/keystone` with the PHP namespace `RefactorCircus\Keystone` (it was `jayi/foundation` and `JayI\Foundation`), and its provider is `KeystoneServiceProvider`. Update `composer.json` requirements and `use` statements. Old class names are not kept as aliases, so stored values written under them - polymorphic `*_type` columns, audit subjects, Pennant feature names - need updating to the new names.

### Added

- The shared runtime for the Refactor Circus suite: the `Action` base, the action and model event contracts, `DispatchesModelEvents`, the package registry, base service providers, HTTP and MCP request bases, the MCP tool and server bases, the Cortex integration, `PackageException`, the `Policy` base, and `Surface`.
- `Http\Resources\JsonResource` and `ResourceCollection`: `toStructuredResponse()` turns a resource or a list of them into an MCP tool's structured response with the same payload as HTTP - the resource under `data`, `with()` and `additional()` beside it, and `meta` (current page, last page, per page, total) for a paginated list. An empty list still ships as `{data: []}`. Resources describe their fields in `schema()`, and `structuredSchema()` / `collectionSchema()` give a tool's `outputSchema()`; `Testing\StructuredSchema::violations()` checks a tool's output against it.
- `Package::audits()`: a package audits only while refactor-circus/keen is installed and its `{key}.audit.enabled` config key allows it. The history route answers 404 and the history tool is left off the package's MCP server and Cortex while it does not.
- Testing helpers for every package: `Testing\McpTools::call($server, $tool, $arguments)` calls a tool the way a client does (through tool search when the server has it) and fails when a structured answer breaks the tool's output schema; `Testing\Parity::gaps()` lists Actions a surface cannot reach; `Testing\Arch` gives the domain namespaces and classes, Actions missing their starting or finished event, and Data classes without rules, `Arch::modelEventGaps()` (models missing an event for an Eloquent hook) and `Arch::writesOutsideTransactions()` (Actions that write without a `transaction(`, optionally counting a package's own write calls), `Arch::modelsWithoutPolicies()` (models without a policy in `{key}.policies`) and `Arch::literalTableNames()` (files that name a table as a string rather than through `Tables`).
- `Database\Tables`: a package's table names from its `{key}.tables` config, defaults kept for tables a published config leaves out. A package extends it with its `CONFIG` key and `DEFAULTS`, and its models, migrations, rules and joins ask `Tables::name('dashboards')`.
- `PackageServiceProvider::registerNotFoundResponses()`: a missing record on the package's own routes, asked for as JSON, answers a plain `{"message": "Not found."}` 404 rather than Laravel's message naming the model class. Pages (HTML requests) keep Laravel's 404.
- `Pagination\Pagination`: `pages()`, `simple()` and `cursor()` give a list's validation rules, its MCP tool input schema and its answer's `meta` from one definition, so they cannot disagree. `ResourceCollection` answers simple and cursor paginators with matching `meta` (`has_more`; `next_cursor`/`prev_cursor`), and `collectionSchema()` takes the list's pagination. The history endpoint and tool use `Pagination::cursor(default: 25)`.
- `DispatchesModelEvents` builds and dispatches a model's `retrieved` event only while something listens for it (the event or `ModelLifecycleEvent`), or under `Event::fake()`; it fired for every model loaded.
- `Data` reads each class's constructor once per process rather than on every `from()`.
- `Data\Data` and `Data\Missing`: Action input as typed, immutable objects that validate themselves (`from()` checks the subclass's `rules()`, hydrates snake_case keys into cast constructor fields, and keeps fields left out as `Missing`; `fromValidated()` builds from input a request has already validated). An array field marked `#[Data\Attributes\ListOf(ItemData::class)]` is built item by item (Data or backed enums), and a subclass fills fields that need a lookup, such as a model its input names by id, by overriding `prepare()`.
- `Contracts\UnauditedActionEvent`: marks the events of a step that runs once per row or page of a larger job (an import row, an export page), so audit logs skip them; the Actions the step runs and the job's own start and finish are still recorded.
- `Contracts\ReadActionEvent`: marks the events of an action that only reads, so audit logs skip them whatever their names.
- Audit seams for refactor-circus/keen: `AuditTrail` (bound to `NullAuditTrail` until Keen is installed), `Auditable`, `AuditHooks`, and a history endpoint and MCP tool for every package.

### Changed

- `Http\Requests\Request` refuses a guest with 401 (`AuthenticationException`) rather than 403; a signed-in user without the ability still gets 403.
- `Policy::allowsOn()` takes any `?Authenticatable`, not only Eloquent users, and a null user, so a parent policy that lets guests in decides for its children too.
- A nested `Data` field is built with `fromValidated()` from the parent's validated input rather than validated again with its own rules, so a request validates once and lookup rules (`exists`) run once. List the nested fields' rules under its key in the parent's `rules()` (`address.city`; `required_with:address` when the field is optional).
- The Cortex integration resolves its server's tool names once, on the first agent tool call, rather than building every tool of every package on each call to check whether it owns it.
- `PackageRegistry::for()` remembers the package each class belongs to (cleared when a package registers), and `Surface` builds its sorted route prefixes once (rebuilt when `route()` names one or a package registers), so the lookups base classes make on every request, tool and audit entry no longer scan.
- Who counts as a guest is `Request::isGuest()` (no Laravel user by default); a request whose callers identify another way overrides it to get 403 instead of 401.

### Fixed

- A Data field typed `BackedEnum|string` (or the abstract `Data`) no longer fails: the interface is not cast to, so the value falls through to the next type.
  
- Requires PHP 8.5 or later.
  
