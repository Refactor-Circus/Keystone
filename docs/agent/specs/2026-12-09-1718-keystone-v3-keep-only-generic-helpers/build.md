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
