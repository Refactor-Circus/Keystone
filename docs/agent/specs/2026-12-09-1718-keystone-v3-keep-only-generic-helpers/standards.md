# Standards for Keystone v3: keep only generic helpers

| Standard | File | Source | Why it applies |
| --- | --- | --- | --- |
| architecture/dependencies | vendor/refactor-circus/standards/standards/architecture/dependencies.md | refactor-circus/standards@dev-main | The reason for the release: the base package keeps only generic helpers and names no suite package; anticipates the rewrite (require siblings, no `class_exists()` guards for suite packages) |
| architecture/public-api | vendor/refactor-circus/standards/standards/architecture/public-api.md | refactor-circus/standards@dev-main | Removing documented extension points is breaking (major); the new hooks are documented registration methods on a final service |
| architecture/service-providers | vendor/refactor-circus/standards/standards/architecture/service-providers.md | refactor-circus/standards@dev-main | `PackageServiceProvider` loses `registerCortex()`/`loadHistoryRoutes()`; `KeystoneServiceProvider` bindings change; `loadApiRoutesFrom()` widens |
| architecture/container-bindings | vendor/refactor-circus/standards/standards/architecture/container-bindings.md | refactor-circus/standards@dev-main | `McpHooks` bound as a singleton (code-registered state); audit bindings removed |
| architecture/configuration | vendor/refactor-circus/standards/standards/architecture/configuration.md | refactor-circus/standards@dev-main | The shared config shape checked by `ConfigShape` drops `audit` and `cortex`; `routePrefix()`/`routeMiddleware()` keep cast-plus-default reads |
| data/value-objects | vendor/refactor-circus/standards/standards/data/value-objects.md | refactor-circus/standards@dev-main | `Package` loses its private history closure and fluent setter; new readers follow the existing method style for config-derived values |
| http/routes | vendor/refactor-circus/standards/standards/http/routes.md | refactor-circus/standards@dev-main | Routes loaded for another package go in that package's shared group with its `{key}.` name prefix |
| testing/arch-tests | vendor/refactor-circus/standards/standards/testing/arch-tests.md | refactor-circus/standards@dev-main | New arch rules: `src/` never uses `RefactorCircus\\Keen`, `RefactorCircus\\Cortex` or `Laravel\\Ai` |
| testing/test-layers | vendor/refactor-circus/standards/standards/testing/test-layers.md | refactor-circus/standards@dev-main | Tests of moved code leave with it; hooks tested at their own seam with fixture packages |
