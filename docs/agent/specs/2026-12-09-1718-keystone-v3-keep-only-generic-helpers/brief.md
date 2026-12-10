Risk: high

## What changed
- Removed: the `Audit\*` classes, `UnauditedActionEvent`, `Cortex\CortexIntegration`, the history controller, request and MCP tool, `Package::audits()`, `authorizeHistory()`, `registerCortex()`, `loadHistoryRoutes()`, `Server::withoutHistory()`, and the `audit` and `cortex` config sections. Also removed: the `laravel/ai` dev dependency and the Cortex PHPStan ignore.
- Added `Mcp\McpHooks` (hooks for tools, instructions and descriptions), `PackageRegistry::each()`, `Package::routePrefix()`, `routeMiddleware()` and `tools()`, `loadApiRoutesFrom($routes, $package)`, `Surface::entered()`, and `McpTools::call()` with a tool instance.
- `Mcp\Server::createContext()` and `Mcp\Tool::description()` now go through the hooks. `Request::persist()` keeps a surface that was entered.
- Docs: README "Extension hooks", CHANGELOG, a new UPGRADE.md, and AGENTS.md. `composer.json` branch alias is now 3.0.x-dev.

## Why
Keystone becomes a package-agnostic helper library (ticket #20, v3.0.0). Audit and history move to Keen and the Cortex integration moves to Cortex. Those packages get generic hooks so they can add routes, tools, instructions and descriptions to every package from outside. Decisions D-001 to D-010 shaped it:
- Hook tools are added inside the `ToolSearch` group.
- A clashing hook tool is skipped and reported.
- A throwing hook callback falls back to the declared tools, instructions or description.
- A non-list `routes.middleware` falls back to the default.

## Look at
- src/Mcp/Server.php:33: `createContext()` swaps and restores `$tools` inside try/finally. Check idempotence, the tool-search grouping, and the clash and throw handling.
- src/Mcp/McpHooks.php:1: callback ordering, error reporting and fallbacks.
- src/Packages/PackageRegistry.php:44: `register()` runs the `each()` callbacks only for new keys, after the owner cache is cleared. See also `each()` at line 72.
- src/Support/ServiceProvider.php: `loadApiRoutesFrom()` with the `$package` argument. It must keep the root prefix for `''` and respect `routes.enabled` and cached routes.
- src/Mcp/Requests/Request.php: `persist()` surface semantics. A leaked `enter()` now stamps later MCP requests.

## Tested
Round 2 gate: PASS. `composer test` passed (PHPStan 0 errors, Pint, type coverage 100%, Pest 390/390), as did `lint:check` and `ringside check`.
- 1, 5, 6: PackageFilesTest and ArchTest.
- 3: KeystoneServiceProviderTest.
- 4: ConfigShapeTest.
- 7: the Authorization and Authorizer tests are absent from the diff, and SurfaceTest only gained cases.
- 8: McpHooksTest.
- 9-13: ServerHooksTest.
- 14: ToolDescriptionTest.
- 15-16: SurfaceTest and McpTest.
- 17: PackageTest.
- 18: ApiRoutesForPackageTest.
- 19: PackageRegistryEachTest.
- 20: TestingHelpersTest.
- 21-24: DocumentationTest.
- 26: `composer test`.

## Risks
- Breaking major release. Every consumer breaks on 3.0, so they stay on `^2.1` until migrated. Keen v3 and Cortex v3 must land first.
- Public contract and dependency changes: classes and methods removed, `composer.json` changed, config sections no longer checked.
- Surface behaviour change: an MCP request run inside `using()` or `enter()` now records that surface instead of `mcp`.
- Hook callbacks run on every request, and on every `tools/list` for descriptions. A description callback that calls `$tool->description()` recurses. This is documented but not guarded.
- 2.x `authorizeHistory()` rules are not carried over. Keen v3 must default-deny history until a rule is registered.
- Standards drift (`standards-feedback.md` row added): the vendor standards may still mention `registerCortex()` and `loadHistoryRoutes()`.
- Findings left: none (nits: 0).
