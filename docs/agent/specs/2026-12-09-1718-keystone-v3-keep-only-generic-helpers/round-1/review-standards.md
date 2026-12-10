VERDICT: PASS

Standards review, round 1. No findings at or above minor.

- architecture/dependencies: src/ names no suite package; arch rules and the cortex/keen scan enforce it. Drift recorded in docs/agent/standards-feedback.md.
- architecture/public-api: McpHooks is final, closures private, registration methods documented.
- architecture/service-providers: registerCortex()/loadHistoryRoutes() removed; loadApiRoutesFrom() widened with a null default. Drift recorded.
- architecture/container-bindings: McpHooks bound with singletonIf (code-registered state); audit bindings removed.
- architecture/configuration: routePrefix()/routeMiddleware() read config with a type check and a default; ConfigShape drops audit and cortex.
- data/value-objects: Package loses its private closure and setter; new readers are methods.
- http/routes: the group keeps prefix, middleware and the {key}. name prefix from the package, skips cached routes and routes.enabled=false.
- testing/arch-tests: new arch rules added with strict-types baseline intact.
- testing/test-layers: new tests refer to routes by name; fixtures live in tests/Fixtures.
