# Keystone v3: keep only generic helpers

Ticket: [Refactor-Circus/Keystone#20](https://github.com/Refactor-Circus/Keystone/issues/20) · Release: **v3.0.0** (major, breaking)

## Goal

Keystone becomes a helper package of reusable, package-agnostic code. Audit and history leave for Keen, the Cortex integration leaves for Cortex, and Keystone gains a few small generic hooks so Keen can add a history route and tool to every package, and Cortex can discover and register every package's MCP server, tools, instructions and descriptions, from the outside. Supporting additions make those hooks usable and testable: route loading for another package (`loadApiRoutesFrom($package)` with `Package::routePrefix()`/`routeMiddleware()`/`tools()`), registry iteration (`PackageRegistry::each()`), surface preservation (`Surface::entered()` and the `persist()` change) and a testing helper (`McpTools::call()` accepting a tool instance).

## Acceptance criteria

### Removed

1. None of these classes or interfaces exist (`class_exists()`/`interface_exists()` false, and no file left under `src/`): `Audit\AuditHooks`, `Audit\History`, `Audit\NullAuditTrail`, `Audit\Contracts\AuditTrail`, `Audit\Contracts\Auditable`, `Audit\Data\AuditEntry`, `Audit\Data\AuditFilter`, `Audit\Data\AuditPage`, `Contracts\UnauditedActionEvent`, `Cortex\CortexIntegration`, `Http\Controllers\HistoryController`, `Http\Requests\ListHistoryRequest`, `Mcp\Requests\ListHistoryMcpRequest`, `Mcp\Tools\ListHistoryTool` (all under `RefactorCircus\Keystone\`). `src/Audit/` and `src/Cortex/` are gone.
2. These methods do not exist (`method_exists()` false): `Packages\Package::audits()`, `authorizeHistory()`, `decidesHistory()`, `allowsHistory()`; `Support\PackageServiceProvider::registerCortex()`, `loadHistoryRoutes()`; `Mcp\Server::withoutHistory()`. `Package` has no `historyCheck` property.
3. `KeystoneServiceProvider::register()` binds `PackageRegistry`, `Surface` (scoped), `Mcp\McpHooks`, `Abilities`, `Permissions` (→ `GatePermissions`) and `Roles` (→ `NullRoles`), each with `*If`. Tested as: each listed abstract is bound after boot; a stub bound before `register()` survives for each; `McpHooks` resolves to the same instance twice; the fully-qualified names of the removed audit abstracts (`RefactorCircus\Keystone\Audit\AuditHooks`, `RefactorCircus\Keystone\Audit\Contracts\AuditTrail`) are not bound (a string check, since the classes no longer exist).
4. `Testing\ConfigShape::SECTIONS` is `['routes', 'mcp', 'authorization', 'abilities', 'policies']`. A config that also has `audit` and `cortex` sections, in any position and with any values (including `cortex.enabled => false` and a non-array `audit`), yields the same violations as the same config without them.
5. Arch tests: `RefactorCircus\Keystone` does not use `RefactorCircus\Keen`, `RefactorCircus\Cortex` or `Laravel\Ai`; and no file under `src/` matches `/\b(cortex|keen)\b/i`, so string references such as `class_exists('RefactorCircus\\Cortex\\...')` and docblock mentions are caught too. The reword of every doc comment is mandatory, even where "keen" or "cortex" is an ordinary word; the same scan also covers `config/` and `stubs/` when they exist.
6. `composer.json` has no `laravel/ai` in `require-dev` or `suggest`, and `extra.branch-alias.dev-main` is `3.0.x-dev`; `phpstan.neon.dist` has no `RefactorCircus\\Cortex` ignore. Criteria 1 and 6 are asserted by `tests/Unit/PackageFilesTest.php`, which reads `composer.json` and `phpstan.neon.dist` and scans `src/` for the removed paths.

### Kept

7. `Contracts\ReadActionEvent`, every class under `Authorization\`, `Auth\Authorizer`, `Policies\Policy`, `Testing\FakePermissions`, `Testing\FakeRoles`, `Support\Surface` and `Mcp\Requests\Request::forPackage()` keep their signatures and behaviour: `AuthorizationContractTest`, `AuthorizationFakesTest`, `AbilitiesTest`, `AuthorizerTest` pass unmodified, and `SurfaceTest` passes with only additions. The verify step checks this: those test files have an empty git diff, except additive changes to `SurfaceTest`.

### Added: generic hooks

8. `RefactorCircus\Keystone\Mcp\McpHooks` is a `final` class, resolved as one shared instance after boot, with exactly the public methods listed under Design.
9. **Tools hook, plain server.** With `McpHooks::tools(fn (Package $p) => [...])` registered, a package server that lists its tools without `ToolSearch` offers its declared tools plus the hook's tools (class strings or `Tool` instances) in `tools/list`, and a hook tool given as an instance can be called (`Server::tool($instance)` and `McpTools::call()`) and answers. The callback receives the `Package` the server belongs to, so a hook returning tools only for package `acme` adds nothing to another package's server. Cases cover both a class-string tool and a `Tool` instance.
10. **Tools hook, tool search.** On a server whose `$tools` is `[ToolSearch::class => self::TOOLS]`, the hook's tools are added inside that group: tool search finds them by name and `McpTools::call()` runs them through the execute entry point; they are not listed as top-level tools. Cases cover both a class-string tool and a `Tool` instance: found by name, run through the execute entry point, and absent from top-level `tools/list`. While writing the fixtures, confirm that `laravel/mcp` (at the lowest supported version, see 26) accepts instances in `$tools` and inside a `ToolSearch` group; raise the `composer.json` constraint if it does not.
11. **Idempotent context.** Calling `createContext()` twice on one server instance gives the same tool list both times (no duplicates), and the server's declared `$tools` are unchanged afterwards, including after a call during which a tools callback threw (a later `createContext()` still returns the declared tools). With no hook registered, `createContext()` yields exactly what `Laravel\Mcp\Server::createContext()` yields.
12. **No package, no hooks.** A `Mcp\Server` subclass whose class no registered package owns gets no hook tools and keeps its declared instructions; the hooks' callbacks are not called.
13. **Instructions hook.** `McpHooks::instructions(fn (Package $p): ?string)` callbacks are asked in registration order; the first non-null answer replaces the server's declared instructions in its `ServerContext`; when all answer null, the declared instructions stay.
14. **Description hook.** `Mcp\Tool::description()` returns the first non-null answer of the `McpHooks::description(fn (Tool $tool, Package $package): ?string)` callbacks, in registration order, else the declared description. A `Mcp\Tool` subclass no package owns returns its declared description without calling the callbacks.
15. **Surface.** `Surface::entered(): ?string` returns the innermost surface set with `enter()`/`using()`, or null when none is (a surface that only comes from the route name, the console or the `code` fallback is not "entered"). Cases: nested `using()` returns the inner surface, then the outer one after the inner ends; null after `leave()`; null after a `using()` closure that threw; null after `using()` returns; null on a new request-scoped `Surface` instance; null when only a route-name or console surface applies.
16. **MCP requests keep an entered surface.** `Mcp\Requests\Request::persist()` runs its action as `Surface::entered() ?? 'mcp'`: inside `$surface->using('agent', ...)` (or after `enter('agent')`) the action sees `agent`; otherwise `mcp` (existing "marks mcp calls with the mcp surface" test passes). A surface does not leak: after `using()` returns or `leave()` is called, the next MCP request records `mcp` again.
17. **Package data.** `Package::routePrefix(): string` is the package's `routes.prefix` config value when it `is_string()` (including `''`, which mounts routes at the root exactly as `loadApiRoutesFrom()` does today), else its key. `Package::routeMiddleware(): list<string>` is `routes.middleware` as a list, or `['api', 'auth:api']` when absent; how a non-list value is handled is an open question (see Risks). `Package::tools(): list<class-string<Laravel\Mcp\Server\Tool>>` is the package server's `TOOLS` constant, or `[]` when the package has no server or the server declares no `TOOLS`.
18. **Routes for another package.** `Support\ServiceProvider::loadApiRoutesFrom(string|Closure $routes, ?Package $package = null)` loads into `$package`'s API group when given: prefix `$package->routePrefix()`, middleware `$package->routeMiddleware()`, name prefix `{$package->key}.`; nothing is loaded while that package's `routes.enabled` is off or routes are cached. Fixtures: `acme`, the existing `Bare` package (provider `tests/Fixtures/Bare/BareServiceProvider.php`; add a config file only if the test needs one) and a package with `routes.enabled` false. The cached-routes state is faked by stubbing `Application::routesAreCached()`. A provider of fixture package `bare` loading `GET history` for `acme` produces route `acme.history` at `/{acme prefix}/history` with acme's middleware. With `$package` null, behaviour is unchanged (existing route test passes), and `routes.prefix => ''` still yields root routes through both call forms (with and without `$package`).
19. **Iterating packages.** `PackageRegistry::each(Closure $callback): void` calls `$callback(Package)` once for every package already registered, in registration order, and once for each package registered later under a new key. Callbacks run in the order they were added. A callback that registers another package from inside `each()` works: the new package reaches every callback (one test). Registering a package again under an existing key replaces it (as today) without calling the callbacks again (one test); callbacks should therefore capture the package key and resolve the `Package` through `PackageRegistry` when they need it, not hold the instance. A package registered after routes are loaded or cached is not picked up by `loadApiRoutesFrom()`.
20. **Testing helper.** `Testing\McpTools::call(string $server, string|Tool $tool, array $arguments = [], bool $checkSchema = true)` accepts a tool instance as well as a class string, for both plain and tool-search servers, with the output schema still checked.

### Documentation and release

21. `README.md` has no "Audit seams" section and no mention of `registerCortex()`, `loadHistoryRoutes()`, `CortexIntegration`, `ListHistoryTool`, `AuditTrail` or `authorizeHistory()`; its provider example calls only `registerPolicies()` and `registerMcpServer()`; its config example and `ConfigShape` paragraph list only `routes`, `mcp`, `authorization`, `abilities`, `policies`. A new "Extension hooks" section documents each hook from criteria 8–20 with one example that adds a route and an MCP tool to every package. `tests/Feature/DocumentationTest.php` asserts these, and finds in that section at least: `McpHooks`, `tools(`, `instructions(`, `description(`, `Surface::entered`, `routePrefix`, `routeMiddleware`, `Package::tools`, `loadApiRoutesFrom`, `PackageRegistry::each`, `McpTools::call`. The section also warns about duplicate tool names, description callbacks recursing, that callbacks run on every request (every `tools/list` for descriptions, once per tool) and must be cheap, that `Surface::enter()` must be paired with `leave()` (prefer `using()`), and that `each()` callbacks capture the package key.
22. `CHANGELOG.md` `[Unreleased]` states the release is v3.0.0 and has `### Breaking` (every removal in criteria 1–4 and 6, and the surface change in 16), `### Added` (criteria 8, 15, 17–20), and a note that Keen v3 and Cortex v3 take over the removed features and that every other suite package stays on `^2.1` until its own migration.
23. A new `UPGRADE.md` has "Upgrading to 3.0 from 2.x" with a table mapping each removed class, method and config check to its replacement (the table under "Upgrade" below), plus the steps a package takes: drop `registerCortex()` and `loadHistoryRoutes()` calls, drop its `ListHistoryTool` subclass from `TOOLS`, move `authorizeHistory()` to Keen (register the rule before the history route goes live; Keen's default must be deny when no rule is registered), switch audit imports to Keen, require `refactor-circus/keen ^3.0` when it emits audit hooks or `Auditable` events, and keep its `audit`/`cortex` config sections (Keen and Cortex read them).
24. `CLAUDE.md` and `AGENTS.md` "Role in the suite" describe Keystone as generic helpers only: no "audit seams", no `class_exists()` rule for integrations, no "history routes"; they state that Keystone names no suite package and that packages require the siblings they integrate with.
25. Tests that only covered moved code are deleted, and no test references a removed class or method: `tests/Feature/HistoryTest.php`, `tests/Unit/AuditHooksTest.php`, `tests/Unit/CortexIntegrationTest.php`, `tests/Fixtures/FakeAuditTrail.php`, `tests/Fixtures/cortex-services.php`, `tests/Fixtures/Acme/Mcp/Tools/ListAcmeHistoryTool.php`; `tests/Fixtures/Acme/AcmeServiceProvider.php` (drop the `registerCortex()` and `loadHistoryRoutes()` calls) and `tests/Fixtures/Acme/Mcp/AcmeServer.php` (drop the `ListAcmeHistoryTool` import and `TOOLS` entry) are updated; the Cortex cases in `tests/Feature/McpTest.php`, the history call in `tests/Unit/TestingHelpersTest.php`, the audit/cortex cases in `tests/Unit/ConfigShapeTest.php`, and the `audit`/`cortex` sections of `tests/config/acme.php` are replaced by the cases for criteria 4 and 9–20. Mapping (recorded in `tasks.md` and confirmed by the verify step): criterion 3 `tests/Unit/KeystoneServiceProviderTest.php`; 4 `ConfigShapeTest`; 1, 5, 6 `PackageFilesTest` and the arch tests; 9–13 `tests/Feature/ServerHooksTest.php`; 14 `tests/Unit/ToolDescriptionTest.php`; 8 and the `McpHooks` unit cases `tests/Unit/McpHooksTest.php`; 15–16 `SurfaceTest` and `McpTest`; 17 `PackageTest`; 18 `tests/Feature/ApiRoutesForPackageTest.php`; 19 `tests/Unit/PackageRegistryEachTest.php`; 20 `TestingHelpersTest`; 21 `DocumentationTest`.
26. `composer test` passes: PHPStan, Pint, type coverage at 100% and `vendor/bin/pest` (including the arch tests). The run also covers the minimum supported `laravel/mcp` (`composer update --prefer-lowest`).

## Design

### Removed

| Removed | Where it goes |
| --- | --- |
| `Audit\Contracts\AuditTrail`, `Audit\NullAuditTrail`, `Audit\Data\{AuditEntry,AuditFilter,AuditPage}`, `Audit\AuditHooks`, `Audit\Contracts\Auditable`, `Audit\History` | Keen v3 |
| `Contracts\UnauditedActionEvent` | Keen v3 |
| `Http\Controllers\HistoryController`, `Http\Requests\ListHistoryRequest`, `Mcp\Requests\ListHistoryMcpRequest`, `Mcp\Tools\ListHistoryTool` | Keen v3 (one controller/request/tool serving every package, added through the hooks below) |
| `Package::audits()` | Keen v3 (reads `{key}.audit.enabled` with `Package::flag()`) |
| `Package::authorizeHistory(Closure)`, `decidesHistory()`, `allowsHistory(?Authenticatable, Model\|string\|null)` and the private `$historyCheck` | Keen v3 (per-package history rule registered with Keen) |
| `PackageServiceProvider::loadHistoryRoutes()` | Keen v3 (adds `{prefix}/history` to every package) |
| `Mcp\Server::withoutHistory(array)` and the history filtering in `createContext()` | Keen v3 (only adds the tool while the package audits) |
| `Cortex\CortexIntegration` | Cortex v3 |
| `PackageServiceProvider::registerCortex()` | Cortex v3 (pulls every package from the registry) |
| Cortex lookups in `Mcp\Server::createContext()`, `Mcp\Tool::description()`, `Mcp\Requests\Request::persist()` | Generic hooks below |
| `audit` and `cortex` in `ConfigShape::SECTIONS` and their `enabled` checks | Keen/Cortex own checks, if any |
| `KeystoneServiceProvider` bindings of `AuditHooks` and `AuditTrail` → `NullAuditTrail` | Keen v3 binds its own |
| `laravel/ai` in `require-dev` and `suggest`; the Cortex ignore in `phpstan.neon.dist` | — |

Doc comments that mention audit logs, Keen or Cortex (`Package`, `PackageRegistry`, `Surface`, `ReadActionEvent`, `Mcp\Requests\Request`, `Mcp\Server`, `PackageServiceProvider`, `KeystoneServiceProvider`, `Testing\ConfigShape`) are reworded generically ("an audit log", "an agent runtime") so the criterion 5 scan passes. `ReadActionEvent` stays: "an action that only reads; listeners such as an audit log may skip it".

### Added

```php
namespace RefactorCircus\Keystone\Mcp;

use Closure;
use Laravel\Mcp\Server\Tool as McpTool;
use RefactorCircus\Keystone\Packages\Package;

/**
 * What other packages add to every package's MCP server: extra tools,
 * instructions and tool descriptions. Fill it from a provider's boot().
 */
final class McpHooks
{
    /** @param Closure(Package): iterable<McpTool|class-string<McpTool>> $tools */
    public function tools(Closure $tools): self;

    /** @param Closure(Package): ?string $instructions */
    public function instructions(Closure $instructions): self;

    /** @param Closure(Tool, Package): ?string $description  Tool = Keystone's Mcp\Tool */
    public function description(Closure $description): self;

    /** @return list<McpTool|class-string<McpTool>>  every callback's tools, in registration order */
    public function toolsFor(Package $package): array;

    /** The first non-null answer, in registration order. */
    public function instructionsFor(Package $package): ?string;

    /** The first non-null answer, in registration order. */
    public function descriptionFor(Tool $tool, Package $package): ?string;
}
```

Bound with `singletonIf()` in `KeystoneServiceProvider::register()` (code-registered state; [[container-bindings]]). Closures are private; the class exposes no state.

```php
// Packages\Package
public function routePrefix(): string;          // routes.prefix, else key
/** @return list<string> */
public function routeMiddleware(): array;       // routes.middleware, else ['api', 'auth:api']
/** @return list<class-string<\Laravel\Mcp\Server\Tool>> */
public function tools(): array;                 // the server's TOOLS constant, else []

// Packages\PackageRegistry
/** @param Closure(Package): void $callback */
public function each(Closure $callback): void;  // now for every package, later for each new key

// Support\ServiceProvider (signature widened; default keeps today's behaviour)
protected function loadApiRoutesFrom(string|Closure $routes, ?Package $package = null): void;

// Support\Surface
public function entered(): ?string;             // innermost enter()/using() surface, or null

// Testing\McpTools (signature widened)
public static function call(string $server, string|\Laravel\Mcp\Server\Tool $tool, array $arguments = [], bool $checkSchema = true): TestResponse;
```

### Changed behaviour

- **`Mcp\Server::createContext()`** finds its package with `PackageRegistry::for(static::class)`. With no package, it returns `parent::createContext()`. Otherwise it computes `McpHooks::toolsFor($package)` first, before touching `$this->tools`, then builds the tool list from the declared `$this->tools` plus that result — inside the `ToolSearch::class` group when the declared tools have one, else appended at the top level — sets it for the duration of `parent::createContext()` only, keeping the swap and the restore entirely inside the `try`/`finally`, and restores the declared list in a `finally`, so repeated calls do not accumulate. Then `McpHooks::instructionsFor($package)`, when non-null, replaces `$context->instructions`. Duplicate tool names still throw from laravel/mcp; avoiding them is the hook author's job (documented).
- **`Mcp\Tool::description()`**: `$package === null ? parent::description() : (McpHooks::descriptionFor($this, $package) ?? parent::description())`. The docblock warns that a description callback must not call `$tool->description()` (it would recurse); use `name()`.
- **`Mcp\Requests\Request::persist()`**: `$surface->using($surface->entered() ?? 'mcp', ...)`.
- **`Support\ServiceProvider::loadApiRoutesFrom()`**: `$package ??= $this->package()`; checks that package's `routes.enabled`; group `Route::prefix($package->routePrefix())->middleware($package->routeMiddleware())->name($package->key.'.')`. `PackageServiceProvider::registerMcpServer()` is unchanged.
- **`PackageRegistry::register()`**: when the key is new, runs every `each()` callback for the package after storing it (after clearing the owner cache, so callbacks can use `for()`).

### How Keen and Cortex use the hooks (informative; built in their own specs)

```php
// Keen v3, in a provider's boot():
$packages = $this->app->make(PackageRegistry::class);

$packages->each(fn (Package $package) => $this->loadApiRoutesFrom(
    fn () => Route::get('history', HistoryController::class)->name('history.index')->defaults('package', $package->key),
    $package,
));

$this->app->make(McpHooks::class)->tools(
    fn (Package $package): array => $package->server !== null && Keen::audits($package)
        ? [new ListPackageHistoryTool($package)]
        : [],
);

// Cortex v3, in a provider's boot():
$packages->each(function (Package $package): void {
    if ($package->server !== null && $package->flag('cortex.enabled', true)) {
        // register $package->server and $package->tools() (+ McpHooks::toolsFor($package)) with Cortex's registries
    }
});
$hooks->instructions(fn (Package $package): ?string => /* published override for $package->server */);
$hooks->description(fn (Tool $tool, Package $package): ?string => /* published override for $tool->name() */);
// agent tool calls: Surface::enter('cortex') / leave() around laravel/ai tool events, as today
```

Keen's history request answers for the routed package with `Http\Requests\Request` + the `package` route default (as `ListHistoryRequest` does now) and `Mcp\Requests\Request::forPackage()`; authorization uses `Auth\Authorizer::for($package)`.

### Upgrade

`UPGRADE.md` "Upgrading to 3.0 from 2.x" carries this table:

| 2.x | 3.0 |
| --- | --- |
| `$this->registerCortex()` | Delete. Cortex v3 registers every package whose `{key}.cortex.enabled` is on. |
| `$this->loadHistoryRoutes()` | Delete. Keen v3 serves `{prefix}/history` for every package. |
| `ListHistoryTool` subclass in the server's `TOOLS` | Delete the class and the entry. Keen v3 adds the history tool to every package server. |
| `Server::withoutHistory($tools)` | Delete; the tool is no longer declared. |
| `Package::authorizeHistory($check)` | Register the rule with Keen v3 (see Keen's UPGRADE). |
| `Package::audits()` | Keen v3's equivalent. |
| `Audit\*`, `Contracts\UnauditedActionEvent` | The same classes in Keen v3's namespace; require `refactor-circus/keen ^3.0`. |
| `Cortex\CortexIntegration` | Cortex v3 internals; nothing to call. |
| `ConfigShape` checking `audit`/`cortex` | Keep the sections in your config; Keystone no longer checks them. |
| `laravel/ai` suggestion | Gone; Cortex requires it. |

### Standards

Follows `architecture/dependencies`: the base package now holds only generic helpers and names no suite package; this also anticipates the rule being rewritten (shaping D6), under which packages require the siblings they integrate with instead of guarding them with `class_exists()`. `architecture/service-providers` in refactor-circus/standards may still list `registerCortex()`/`loadHistoryRoutes()` among the base helpers; that file is fixed by the separate Standards PR, so the implementer records any such drift in `docs/agent/standards-feedback.md` rather than editing vendor files.

## Out of scope

- Building history in Keen and the registry pull in Cortex, and their v3 releases (their own specs, which build against this job's worktree via a gitignored `composer.local.json` path repository until v3.0.0 is tagged).
- Migrating Guardian, Polycart, Roster, Showroom, Impex, PennantPlus, Atrium, Foundry, Troupe, RingMaster, Spotlight; they stay on `^2.1`.
- Editing refactor-circus/standards (`architecture/dependencies`, `architecture/service-providers`).
- Tagging or publishing v3.0.0; the entry stays under `[Unreleased]`.
- Trackable (already in Spotlight).
- Deprecation shims or a 2.x bridge release.

## Risks and open questions

- **Every consumer breaks on 3.0.** Mitigated by `^2.1` constraints and the `3.0.x-dev` branch alias; Keen and Cortex must land their v3 before anything else migrates.
- **Surface semantics change (criterion 16).** Any MCP request run inside a caller's `using()`/`enter()` now records that surface instead of `mcp`. Today only Cortex enters a surface around tool calls; `Polycart::using()` and Roster's `using('import', ...)` wrap actions, not MCP requests. Noted in CHANGELOG.
- **Hook tool name clashes.** laravel/mcp throws on duplicate tool names; a package still declaring its own `ListHistoryTool` subclass while Keen adds one would break — only possible after a consumer moves to 3.0 without following UPGRADE.
- **Description recursion.** A description callback that calls `$tool->description()` recurses; documented, not guarded.
- **Per-request hook cost.** `createContext()` runs `toolsFor()` and `instructionsFor()` on every MCP request, and `description()` runs every description callback for each tool on each `tools/list`. A callback that queries the database costs a query per call; documented in the `McpHooks` docblock and README, no memoization.
- **Leaked `enter()`.** An `enter()` without `leave()` in a long-lived process stamps later MCP requests with that surface (criterion 16); documented, `using()` preferred.
- **History authorization hand-off.** 2.x `authorizeHistory()` rules are not carried by Keystone 3.0. Keen v3's spec must default-deny history when no rule is registered, and UPGRADE tells packages to register the rule first.
- **Stale package in hooks.** Replacing a package under an existing key does not rerun `each()` callbacks; they capture the key, not the instance (criterion 19).
- **Design questions already settled** (see `decisions.md`; not to be reopened here): hook home D-001, `authorizeHistory()` replacement D-002, surface preservation D-003, hook tools on a tool-search server D-004, `PackageRegistry::each()` D-005, `ConfigShape` sections D-006.
- **Still open:** duplicate tool names between a hook tool and a declared or other hook tool (laravel/mcp throws, breaking the whole tool list); what a throwing hook callback does to `createContext()` and `description()`; what `Package::routeMiddleware()` returns for a non-list `routes.middleware`; whether the documentation criteria 22-24 get an automated test or a manual verify check.


## Addendum 2026-12-09: spec review decisions (D-007, D-008, D-009, D-010)

- Hook tool clashes: a hook tool whose name is already on the server (declared, or an earlier hook) is skipped and reported with `report()`; the server keeps serving. Tested with a clashing hook.
- Hook failures: any throw from a tools, instructions or description callback is caught and reported; the server falls back to its declared tools, instructions and description. Tested per hook type.
- `Package::routeMiddleware()`: returns `routes.middleware` only when it is a list of strings, else `['api','auth:api']`; tested with a string, an associative array and a mixed list.
- Criteria 21-24 are each asserted in `tests/Feature/DocumentationTest.php`.
