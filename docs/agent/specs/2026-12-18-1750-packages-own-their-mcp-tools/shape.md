# Packages own their MCP tools — Shaping Notes

## Scope

A breaking change to Keystone (next major, v4.0.0). Owner direction: no backwards compatibility; remove, don't deprecate.

1. **Remove cross-package tool injection.** `Mcp\McpHooks::tools()` and `toolsFor()` go, and so does the tool merging in `Mcp\Server::createContext()` (`hookTools()`, `withHookTools()`, the clash reporting). A package's MCP server serves exactly the tools it declares. The `instructions()` and `description()` hooks stay: they change text, not capabilities, and Cortex uses them (`Cortex/src/Domains/Integration/IntegrationServiceProvider.php`).
2. **Make the authorization switch's limits explicit.** `Auth\Authorizer::authenticated()` returns `! enabled() || $user instanceof Model`, so with authorization off a guest passes the request bases' `authorize()`. The model assumes the route middleware always authenticates. Document that `authorization(false)` / `authorization.enabled = false` does not make a surface safe for guests, and record whether `authenticated()` should keep passing guests when authorization is off.
3. **Testing helpers and docs.** `Testing\McpTools` no longer talks about hook tools; its tests stop adding tools through hooks. README, CHANGELOG (breaking, major) and UPGRADE.md.
4. **`Http::preventStrayRequests()`** in the test base, which lacks it.

Built on the unmerged job branch `ring-master/2026-12-18-1414-mcp-schemas-accept-json-objects` (merged in, fast-forward).

## Decisions

Owner approved the work; every choice below was **decided during build, pending owner review**.

1. **Remove, don't deprecate.** `McpHooks::tools()`, `McpHooks::toolsFor()`, the private `Server::hookTools()`, `withHookTools()` and `toolName()` are deleted. `Server::createContext()` keeps only the instructions override; with no instructions hook answering it yields exactly what laravel/mcp yields.
2. **`McpTools::call()` still takes a tool instance.** A server may declare `Tool` instances in its own `$tools`, so the instance path is still real; only the "a tool another package adds" wording goes.
3. **`authenticated()` keeps passing guests when authorization is off (no behaviour change).** Reasons: (a) the documented use of the switch is an operator API or a trusted server-to-server integration, where the route middleware authenticates by other means (a Passport client-credentials token has no user model, so requiring one would lock those integrations out); (b) the suite's own tests, Keystone's fixtures included, call routes and tools as a guest with authorization off; (c) every shipped config keeps `auth:api` on routes and web MCP, and `ConfigShape` fails a config that drops it. The guarantee is the middleware's, so the docs now say so plainly: authorization off is not a guest-safe mode, and a surface reachable without authentication middleware is open to guests. Keen hardens its own history surface to require a user regardless (separate job).
4. **Version.** The CHANGELOG files the change under `Unreleased` as breaking, to release as v4.0.0. The `dev-main` branch alias stays `3.0.x-dev` in this job, so dependents' `^3.0` constraints keep resolving the local checkout while Cortex and Keen catch up; the release bumps it.
5. **Other cross-package hooks are out of scope.** `loadApiRoutesFrom($routes, $package)` and `PackageRegistry::each()` still let a package add routes to another; the brief covers MCP tools only. Recorded as a follow-up.
6. **Fixtures.** Tests that needed a tool on a server now declare it on fixture servers of their own (bound through the container for tools built with an answer), instead of hooking it in.

## Context

- Draft standard (uncommitted, `Standards--package-owned-surfaces` worktree): "a package never injects tools, routes or listeners into another package's surfaces"; siblings ship building blocks the owning package declares behind `{package}.{integration}.{surface}`; `instructions`/`description` text hooks stay allowed; every test base calls `Http::preventStrayRequests()`. This spec implements Keystone's side of it.
- Consumers of the removed API: Cortex `PackageIntegration::hookTools()` calls `toolsFor()`; Keen `AuditServiceProvider` calls `McpHooks::tools()` to add its history tool to every server (also on the open Keen job `history-is-opt-in-per-package`). Cortex `CortexServer` mentions `McpHooks::tools()` in a doc comment. Neither is edited here.
- Product docs: `docs/agent/product/` is empty; aligned with the Keystone role in `AGENTS.md` (generic helpers, names no suite package).
- No visuals: no UI surface.

## Standards

- `architecture/dependencies`: the rule this change serves (draft "surfaces belong to their package").
- `architecture/public-api`: a documented extension point is removed; CHANGELOG/UPGRADE must say so.
- `http/authorization`: the request bases' `authorize()` and the 401/403 split rest on `Authorizer::authenticated()`.
- `testing/test-layers`: test placement, and the draft rule that every test base prevents stray HTTP requests.
