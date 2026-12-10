# Build

## Group 1

Remove audit, history and Cortex; keep an entered surface. Criteria 1, 2, 4, 5, 6, 7, 15, 16, 25.

### Files

- Deleted: `src/Audit/**` (AuditHooks, History, NullAuditTrail, Contracts/AuditTrail, Contracts/Auditable, Data/AuditEntry, Data/AuditFilter, Data/AuditPage), `src/Contracts/UnauditedActionEvent.php`, `src/Cortex/CortexIntegration.php`, `src/Http/Controllers/HistoryController.php`, `src/Http/Requests/ListHistoryRequest.php`, `src/Mcp/Requests/ListHistoryMcpRequest.php`, `src/Mcp/Tools/ListHistoryTool.php`; `tests/Feature/HistoryTest.php`, `tests/Unit/AuditHooksTest.php`, `tests/Unit/CortexIntegrationTest.php`, `tests/Fixtures/FakeAuditTrail.php`, `tests/Fixtures/cortex-services.php`, `tests/Fixtures/Acme/Mcp/Tools/ListAcmeHistoryTool.php`.
- `src/Packages/Package.php`: dropped `audits()`, `authorizeHistory()`, `decidesHistory()`, `allowsHistory()`, `$historyCheck`; doc comment reworded.
- `src/Support/PackageServiceProvider.php`: dropped `registerCortex()`, `loadHistoryRoutes()`; config shape doc lists the five shared sections.
- `src/Mcp/Server.php`: dropped `withoutHistory()` and the `createContext()` override (plain `parent::createContext()` until Group 2 adds the hooks).
- `src/Mcp/Tool.php`: dropped the `description()` override (declared description until Group 2).
- `src/Mcp/Requests/Request.php`: `persist()` runs as `$surface->entered() ?? 'mcp'`; doc comments reworded.
- `src/Support/Surface.php`: added `entered(): ?string`; `current()` uses it; doc comment reworded.
- `src/KeystoneServiceProvider.php`: dropped the `AuditHooks` and `AuditTrail` → `NullAuditTrail` bindings.
- `src/Testing/ConfigShape.php`: `SECTIONS` is `['routes', 'mcp', 'authorization', 'abilities', 'policies']`; `audit`/`cortex` checks removed.
- `src/Packages/PackageRegistry.php`, `src/Contracts/ReadActionEvent.php`: doc comments reworded.
- `composer.json`: `laravel/ai` out of `require-dev` and `suggest`; branch alias `3.0.x-dev`. `phpstan.neon.dist`: Cortex ignore removed. The local lock (`composer.local.lock`, gitignored) no longer has `laravel/ai`.
- Fixtures: `AcmeServiceProvider` (no `registerCortex()`/`loadHistoryRoutes()`), `AcmeServer` (no `ListAcmeHistoryTool`), `tests/config/acme.php` (no `audit`/`cortex`).

### Tests

- New `tests/Unit/PackageFilesTest.php`: criterion 1 classes absent with no file, `src/Audit` and `src/Cortex` gone; criterion 2 methods and the `historyCheck` property absent; `composer.json` has no `laravel/ai` in `require`, `require-dev`, `suggest` and aliases `3.0.x-dev`; `phpstan.neon.dist` has no Cortex ignore.
- `tests/ArchTest.php`: `RefactorCircus\Keystone` does not use `RefactorCircus\Keen`, `RefactorCircus\Cortex`, `Laravel\Ai`; `/\b(cortex|keen)\b/i` scan over `src/`, `config/`, `stubs/` (when present).
- `tests/Unit/ConfigShapeTest.php`: `SECTIONS` exact; five datasets of extra `audit`/`cortex` sections (first, middle, last; `cortex.enabled => false`, non-array and null `audit`) give the same violations as without them; the order and switch cases no longer mention audit/cortex.
- `tests/Unit/SurfaceTest.php` (additions only): nested `using()` inner then outer; null after `using()` returns, after `leave()`, after a throwing `using()`, on a new scoped instance, with only a console or route-name surface.
- `tests/Feature/McpTest.php`: Cortex cases replaced; an MCP call inside `using('agent')` or after `enter('agent')` sees `agent`; the next call after `using()` returns or `leave()` records `mcp`; a call where only the route names a surface records `mcp`.
- `tests/Unit/TestingHelpersTest.php`: the history call and audit imports dropped; `modelsWithoutPolicies` uses an existing fixture class in place of `FakeAuditTrail`.
- `composer lint:check` and `composer analyse` pass. Pest is left to the gate, as instructed.

### Deviations

- `TestingHelpersTest` lost its only positive `McpTools::call()` output-schema case (it used the deleted history tool). No remaining fixture tool declares an output schema, and adding one is outside this group's files. Group 2's criterion 20 cases (`McpTools::call()` with a tool instance, schema still checked) restore that coverage.
- `tests/Feature/DocumentationTest.php` still expects `registerCortex()`/`loadHistoryRoutes()` in the README. Both files belong to Group 4, and the test keeps passing until then because the README is unchanged.

### Retry check

- The retry found every task of the group already committed (dabeae4); no code changes were needed. Re-checked: `composer lint:check` and `composer analyse` pass; the group's test files (`PackageFilesTest`, `ArchTest`, `ConfigShapeTest`, `SurfaceTest`, `McpTest`, `TestingHelpersTest`) pass; no file under `src/` matches `/\b(cortex|keen)\b/i`; `AuthorizationContractTest`, `AuthorizationFakesTest`, `AbilitiesTest`, `AuthorizerTest` have no diff against the base; `SurfaceTest` only has additions.

## Group 3

Package route data, routes for another package, registry iteration. Criteria 17, 18, 19 (and D-009). Commit 2ee2b4b on `ring-master/2026-12-09-1718-keystone-v3-keep-only-generic-helpers--g3`.

### Files

- `src/Packages/Package.php`: added `routePrefix(): string` (string `routes.prefix`, `''` included, else the key), `routeMiddleware(): list<string>` (`routes.middleware` only when it is a list of strings, else `['api', 'auth:api']`, per D-009), `tools(): list<class-string<Laravel\Mcp\Server\Tool>>` (the server's `TOOLS` constant, `[]` with no server or no `TOOLS`).
- `src/Packages/PackageRegistry.php`: added `each(Closure $callback): void` and a private callback list. `register()` clears the owner cache, stores the package, then runs every callback only when the key is new. `each()` walks the live package list until nothing is left, so a package the callback registers during the walk reaches it once, in registration order, and then adds the callback. The docblock tells callbacks to keep the key and resolve through the registry.
- `src/Support/ServiceProvider.php`: `loadApiRoutesFrom(string|Closure $routes, ?Package $package = null)`. It uses `$package ??= $this->package()`, checks that package's `routes.enabled` and cached routes, and builds the group from `routePrefix()`, `routeMiddleware()` and the `{key}.` name prefix. The unused `Repository` import is gone.
- New fixtures: `tests/Fixtures/Bare/BareRoutesForAcmeServiceProvider.php` (package `bare` loads `GET history` named `history` into acme's group), `tests/Fixtures/Closed/ClosedServiceProvider.php` (package `closed` loads a route through both call forms; the tests set `closed.routes.enabled`). No config file added.

### Tests

- `tests/Feature/PackageTest.php` (additions only): `routePrefix()` for a path, `''`, null, a number, an array and absent; `routeMiddleware()` for a list of strings, an empty list (kept as `[]`, as before), a string, an associative array, a mixed list, null and absent; `tools()` for acme (`AcmeServer::TOOLS`), no server, and a server with no `TOOLS` (an inline `ToollessServer`).
- `tests/Feature/ApiRoutesForPackageTest.php`: `acme.history` lands at `shop/history` with acme's middleware when acme's prefix is `shop`; it is served by name at `/{acme prefix}/history`; the provider's own `bare.ping` keeps bare's group; the target package's `routes.enabled` decides, not the provider's own; nothing loads with acme's routes off, for `closed` through either call form while its routes are off (both load once on), or while `routes.cached` is bound true (stubs `Application::routesAreCached()`); `routes.prefix => ''` gives root routes through both call forms.
- `tests/Unit/PackageRegistryEachTest.php`: existing packages in registration order; later new keys; callbacks in the order added; `for()` finds the new package inside a callback; a package registered from inside `each()` reaches every callback; re-registering a key replaces it without calling back; a package registered after a `loadApiRoutesFrom()` call, or while routes are cached, gets no routes. The route cases use an anonymous `ServiceProvider` subclass.
- `composer lint:check` and `composer analyse` pass. The full Pest suite is left to the gate, as instructed. Only this group's test files (`PackageTest`, `ApiRoutesForPackageTest`, `PackageRegistryEachTest`, `SwitchesTest`) were run: 61 passed.

### Deviations

- Behaviour change, by D-009: a non-list `routes.middleware` (a single string, a keyed array, null) now falls back to `['api', 'auth:api']` in `loadApiRoutesFrom()`. Before, it was cast with `(array)`.
- The criterion 19 sentence "a package registered after routes are loaded or cached is not picked up" is tested as two cases: a one-off `loadApiRoutesFrom()` call, and an `each()` callback while routes are cached. An `each()` callback that loads routes for a package registered later, with routes not cached, does load them. That case is not asserted either way.
- `tests/Unit/PackageRegistryEachTest.php` boots the framework for its two route cases (`tests/Pest.php` already applies `TestCase` to `Unit`). The registry cases use a plain `new PackageRegistry`.

### Retry check

- The retry found tasks 3.1 to 3.4 already committed (2ee2b4b), with every file the group owns. No code changes were needed. Re-checked against criteria 17, 18, 19 and D-009. `composer lint:check` and `composer analyse` pass again. Pest is left to the gate.

## Group 2

Generic MCP hooks. Criteria 3, 8, 9, 10, 11, 12, 13, 14, 20 (and D-007, D-008). Commit 831414a on `ring-master/2026-12-09-1718-keystone-v3-keep-only-generic-helpers--g2`.

### Files

- New `src/Mcp/McpHooks.php`: `final`, public methods exactly `tools()`, `instructions()`, `description()` (each returns `self`), `toolsFor()`, `instructionsFor()`, `descriptionFor()`. The callback lists are private. `toolsFor()` concatenates every callback's iterable in registration order. `instructionsFor()` and `descriptionFor()` stop at the first non-null answer. The docblock covers the per-request cost, the skipped duplicate names, a throwing callback falling back to the declared value, and description recursion.
- `src/KeystoneServiceProvider.php`: `singletonIf(McpHooks::class)`; the doc comment mentions the hooks.
- `src/Mcp/Server.php`: `createContext()` finds the package with `PackageRegistry::for(static::class)`. With no package it returns `parent::createContext()`. Otherwise:
  - It computes the hook tools first. `toolsFor()` and the hook tools' name resolution run inside one `try`; a throw is `report()`ed and nothing is added.
  - It drops hook tools whose name is taken (declared tools first, then hooks in order) and reports each clash as an `InvalidArgumentException` naming `[tool-name]` and the server class.
  - It puts the remaining tools inside the `ToolSearch::class` group when one is declared, else after the declared tools.
  - It swaps `$this->tools` only around `parent::createContext()`, inside `try`/`finally`.
  - Then `instructionsFor()` (a throw is reported) replaces `$context->instructions` when non-null.
  - With no tools to add, `$this->tools` is never reassigned. Declared tool names are resolved only when there is a hook tool to check.
- `src/Mcp/Tool.php`: `description()`. With no package it returns `parent::description()`. Otherwise it returns `McpHooks::descriptionFor($this, $package)` (a throw is reported) `?? parent::description()`. The docblock warns about recursion.
- `src/Testing/McpTools.php`: `call(string $server, string|Tool $tool, ...)`. An instance is used as given (for its name and output schema) on both the plain and the execute-tools path.
- New fixtures:
  - `tests/Fixtures/Hooks/HooksServiceProvider.php`: package `hooks`, namespace `RefactorCircus\Keystone\Tests\Fixtures\Hooks`, register-only.
  - `Hooks/Mcp/SearchServer.php`: `[ToolSearch::class => self::TOOLS]` holding `SearchableTool`.
  - `Hooks/Mcp/Tools/{HookTool,InstanceHookTool,ClashingProbeTool,SearchableTool}.php`: each declares an output schema. `InstanceHookTool` answers the `string|int` it was built with, and its schema says string. `ClashingProbeTool` is `#[Name('probe-tool')]`.
  - `tests/Fixtures/Unowned/{UnownedServer,UnownedTool}.php`.
- `composer.json`: unchanged. `laravel/mcp` v1.0.1 (the lowest version `^1.0.1` allows) has the same `ServerContext` as the installed v1.1.2, and its `ToolSearch` constructor is the same too. Both accept `Tool` instances at the top level and inside a `ToolSearch` group, so the constraint needs no raise. This was checked by reading the v1.0.1 source at its tag, not by running `--prefer-lowest`. Group 4's 4.4 runs the suite at prefer-lowest.

### Tests

- `tests/Unit/KeystoneServiceProviderTest.php` (criterion 3):
  - Each of the six abstracts is bound after boot, and Permissions/Roles resolve to `GatePermissions`/`NullRoles`.
  - `McpHooks` and `PackageRegistry` survive `forgetScopedInstances()`, while `Surface` does not (scoped).
  - For each abstract, a stub bound on a fresh container before `register()` survives.
  - The two audit FQCN strings are not bound.
- `tests/Unit/McpHooksTest.php` (criterion 8):
  - The class is final with exactly the six public methods and no public properties, and it resolves as one shared instance.
  - Registration chains.
  - `toolsFor()` concatenates class strings, an empty answer and a generator-yielded instance in order, and passes the package.
  - Instructions and descriptions return the first non-null answer, and later callbacks are not asked; with no answer (or no callback) the result is null.
- `tests/Feature/ServerHooksTest.php`:
  - Criterion 9: a class-string tool and an instance tool on `AcmeServer` show in `tools/list` and answer through `Server::tool()` and `McpTools::call()`. A hook that answers only for `acme` adds nothing to the `hooks` server, and the callback sees both package keys.
  - Criterion 10: on `SearchServer`, both kinds are found by `search_tools`, run through `McpTools::call()` (execute_tools), and are absent from top-level `tools/list`, whose only entries are `search_tools` and `execute_tools`. The declared tool is still served.
  - Criterion 11:
    - Two `createContext()` calls on one instance give the same tool list. For the search server, that is the same search catalog.
    - The declared `$tools` are unchanged afterwards, including after a throwing callback.
    - With no hook, the result `toEqual`s `Laravel\Mcp\Server::createContext()`, invoked through reflection, for both server shapes.
  - Criterion 12: `UnownedServer` lists only `unowned-tool`, keeps its declared instructions, and its tools, instructions and description callbacks are each called 0 times.
  - Criterion 13: instructions are asked in order, and the first non-null answer wins; when every callback answers null, the declared instructions stay.
  - D-007: a clash with the declared `probe-tool`, a clash with an earlier hook tool, and a clash inside the tool search group (no catalog exception) are each skipped and reported (`Exceptions::fake()`), and the server keeps serving.
  - D-008: a throwing tools callback is reported and only the declared tools are served; a throwing instructions callback is reported and the declared instructions are kept.
- `tests/Unit/ToolDescriptionTest.php` (criterion 14 + D-008):
  - The first non-null callback wins, and later ones are not asked.
  - When every callback answers null, the declared description stays.
  - `UnownedTool` keeps its declared description without calling the callbacks.
  - A throwing callback is reported and the declared description returned.
- `tests/Unit/TestingHelpersTest.php` (criterion 20, additions):
  - A `ProbeTool` instance on `AcmeServer` answers, and still fails the schema check (it declares no output schema).
  - A `SearchableTool` instance on `SearchServer` answers through execute_tools.
  - An `InstanceHookTool(42)` hook instance fails "answered outside its outputSchema()", and passes with `checkSchema: false`.
- `composer lint:check` and `composer analyse` pass. Pest was not run, as instructed; the gate runs it.

### Deviations

- A throwing tools callback drops every hook tool for that request (the server serves its declared tools), not only that callback's tools. This follows task 2.4 ("catch and `report()` a throw → no hook tools") and D-008 ("falls back to its declared tools"). A hook tool class string that fails to resolve is treated the same way.
- Clashes are reported as `InvalidArgumentException`, the same class laravel/mcp throws for duplicate names, so no new exception class was added to the public API.

### Retry check

- The retry found every task of the group already committed (831414a) and ticked; the code was not changed. A review of `McpHooks`, `Server::createContext()`, `Tool::description()` and `McpTools::call()` against criteria 3, 8–14, 20, D-007 and D-008 found nothing missing. A fresh run of `composer lint:check` and `composer analyse` passes. Pest is left to the gate, as instructed.

## Group 4

Documentation, upgrade guide and release gate. Criteria 21, 22, 23, 24 (D-010) and 26.

### Files

- `README.md`: the intro says Keystone holds generic helpers and names no suite package. The provider example calls only `registerPolicies()` and `registerMcpServer()`. The config example and its defaults paragraphs list only `routes`, `mcp`, `authorization`, `abilities`, `policies`, and say extra sections are left alone. The `ConfigShape` paragraph names the five sections. In "What it provides", the `CortexIntegration` row is gone, the MCP row points to `McpHooks`, a `Package`/`PackageRegistry` row and an `McpHooks` row are added, and the `Surface` row no longer lists `cortex`. "Audit seams" is replaced by "Extension hooks": `PackageRegistry::each()`, `Package::routePrefix()`/`routeMiddleware()`/`tools()`, `loadApiRoutesFrom($routes, $package)`, `McpHooks` (`tools(`, `instructions(`, `description(`), `Surface::entered()` and `McpTools::call()` with an instance. It has one provider example that adds `GET {prefix}/reports` and a report tool to every package, a test call, and the warnings (skipped duplicate names, per-request cost, description recursion, `enter()`/`leave()` pairing with `using()` preferred, capturing the key in `each()`).
- `CHANGELOG.md` `[Unreleased]`: states v3.0.0. Has the Keen v3 / Cortex v3 / `^2.1` note and a link to UPGRADE.md. `### Breaking` lists every removed class and method, the `KeystoneServiceProvider` bindings, `ConfigShape::SECTIONS`, `laravel/ai`, the phpstan ignore, the `3.0.x-dev` alias, the `persist()` surface change, and the strict `routes.middleware` fallback from Group 3. `### Added` lists `McpHooks`, `Surface::entered()`, the three `Package` methods, the widened `loadApiRoutesFrom()`, `PackageRegistry::each()` and `McpTools::call()`.
- New `UPGRADE.md`: "Upgrading to 3.0 from 2.x" with the spec's table copied as written, followed by the steps. These cover dropping the calls and the history tool, moving `authorizeHistory()` to Keen (register it before the history route goes live; Keen's default must be deny), switching imports, requiring `refactor-circus/keen ^3.0`, keeping the `audit`/`cortex` config sections, and the surface change.
- `AGENTS.md` (`CLAUDE.md` is a symlink to it, so both change together): "Role in the suite" says Keystone holds generic helpers only, names no suite package, and that packages require the siblings they integrate with. It no longer mentions audit seams, the `class_exists()` rule or history routes.
- `docs/agent/standards-feedback.md`: two rows. `architecture/service-providers` still lists `loadHistoryRoutes()` (and `registerAtriumPlugin()`) as helpers. `architecture/dependencies` still asks for `class_exists()` guards in one integration class and cites `CortexIntegration::active()`. Both are left to the separate Standards PR.
- `tests/Feature/DocumentationTest.php`: rewritten (see Tests).

### Tests

- `tests/Feature/DocumentationTest.php`, with fixed strings (D-010) and a `markdownSection()` helper that cuts a section at the next heading of the same or a higher level:
  - Criterion 21: README has none of `## Audit seams`, `registerCortex()`, `loadHistoryRoutes()`, `CortexIntegration`, `ListHistoryTool`, `AuditTrail`, `authorizeHistory()`. The provider example's `boot()` calls exactly `registerPolicies`, `registerMcpServer`. The config example's top-level keys are exactly the five sections, and "Describing a package" never says audit or cortex. The ConfigShape paragraph names the five and neither of those. "Extension hooks" contains each of the 11 required strings, the route-and-tool example, and each warning.
  - Criterion 22: `[Unreleased]` says v3.0.0. `### Breaking` names each removal of criteria 1–4 and 6 and the `persist()`/`Surface::entered()` change. `### Added` names each addition of criteria 8, 15, 17–20. The Keen v3 / Cortex v3 / `^2.1` note is there.
  - Criterion 23: every left-column entry of the spec table is a table row of "Upgrading to 3.0 from 2.x", and every listed step is there, Keen's default deny included.
  - Criterion 24: "Role in the suite" in both `CLAUDE.md` and `AGENTS.md`.
  - The older cases (v2.0.0 and v2.1.0 notes, authorization section, branch alias) are kept, and now use the same section helper. The `registerCortex()`/`loadHistoryRoutes()`/`'cortex' =>` expectations are dropped.
- Only `tests/Feature/DocumentationTest.php` was run (99 passed); `pint --test` passes on it. The full suite is left to the gate, as instructed.

### Deviations

- Task 4.4 is not done. `composer test` and the `composer update --prefer-lowest` pest run (criterion 26's lowest `laravel/mcp`, deferred here by Group 2) were not run, because this build was told not to run the test suite. The gate runs `vendor/bin/pest`, but the prefer-lowest run still needs someone to do it. Group 2 read the `laravel/mcp` v1.0.1 source and found that it accepts `Tool` instances at the top level and inside a `ToolSearch` group.
- `CLAUDE.md` is a symlink to `AGENTS.md`, so the edit was made once, in `AGENTS.md`.

### Retry: release gate (task 4.4)

- The retry found tasks 4.1–4.3 and 4.5 already committed (3107b14). A review against criteria 21–24 and D-010 found nothing missing, so no docs or tests were changed.
- `composer test` passes: PHPStan 0 errors, Pint passes, type coverage 100.0%, and Pest 387 passed (991 assertions), arch tests included.
- The worktree installs through `composer.local.json` with `composer.local.lock` (gitignored). The lock was backed up outside the repo first, then `COMPOSER=composer.local.json composer update --prefer-lowest` was run. That moved `laravel/mcp` from v1.1.2 to v1.0.1, the lowest version `^1.0.1` allows, and moved most other dependencies to their lowest versions; `laravel/framework` resolved to v13.44.1. At these versions, `vendor/bin/pest` passes: 387 tests, 991 assertions. Its only 2 deprecations come from `phpdocumentor/reflection-docblock` 5.3.0 on PHP 8.5, not from Keystone. Running the suite against v1.0.1 confirms Group 2's reading of the source: `Tool` instances work at the top level and inside a `ToolSearch` group, so `composer.json` keeps `^1.0.1`.
- The lock was restored from the backup and reinstalled with `composer install`, which brought `laravel/mcp` back to v1.1.2. No tracked file changed.
- No new deviations.

## Rework round 1

- Finding (minor, documentation): `UPGRADE.md` did not mention the strict `routes.middleware` fallback (D-009), which was only in the CHANGELOG's Breaking list. `UPGRADE.md` now has a table row for "`routes.middleware` as a single string or a keyed array, cast to an array" and step 9. The step says to make `routes.middleware` a list of strings, and that 3.0 ignores any other value and applies the default `api`, `auth:api` with no error.
- `tests/Feature/DocumentationTest.php`: the upgrade-table dataset has the new row, and the steps dataset checks "Make `routes.middleware` a list of strings" and "applies the default `api`, `auth:api` instead".
- `composer test:unit` passes: 390 tests, 997 assertions.
