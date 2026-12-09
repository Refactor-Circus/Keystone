# Keystone v3: keep only generic helpers — Shaping Notes

Ticket: [Refactor-Circus/Keystone#20](https://github.com/Refactor-Circus/Keystone/issues/20)

## Scope

A breaking major release, **v3.0.0**, that shrinks Keystone to generic, package-agnostic helpers.

- **Out of Keystone, into Keen** (user decision 1): the audit seams and every package's history surface: `src/Audit/**` (`AuditTrail`, `NullAuditTrail`, `AuditEntry`, `AuditFilter`, `AuditPage`, `AuditHooks`, `Auditable`, `History`), `Contracts\UnauditedActionEvent`, `Http\Controllers\HistoryController`, `Http\Requests\ListHistoryRequest`, `Mcp\Requests\ListHistoryMcpRequest`, `Mcp\Tools\ListHistoryTool`, and `Package::audits()`, `authorizeHistory()`, `decidesHistory()`, `allowsHistory()`, `PackageServiceProvider::loadHistoryRoutes()`, `Mcp\Server::withoutHistory()`, the `audit` section of `Testing\ConfigShape`.
- **Out of Keystone, into Cortex** (user decision 3): `Cortex\CortexIntegration`, `PackageServiceProvider::registerCortex()`, the Cortex lookups in `Mcp\Server::createContext()`, `Mcp\Tool::description()` and `Mcp\Requests\Request::persist()`, the `cortex` section of `ConfigShape`, the `laravel/ai` dev dependency and suggestion, and the PHPStan ignore for Cortex classes.
- **Stays** (decisions 1–2): `Contracts\ReadActionEvent`, all of authorization (`Permissions`, `Roles`, `Scope`, `ScopeChain`, `GatePermissions`, `NullRoles`, `Abilities`, `Authorizer`, `Policy`, `FakePermissions`, `FakeRoles`), `Surface`, the package registry, base classes, data, pagination, resources and testing helpers.
- **Added**: the generic hooks Keen and Cortex need to do from the outside what Keystone does today from the inside (see spec Design). No Keen or Cortex name appears in `src/`.

This spec only changes Keystone. Keen v3 and Cortex v3 move the code in their own specs, building against this job's worktree through a gitignored `composer.local.json` path repository until v3.0.0 is tagged. Every other consumer stays on `^2.1` until its own migration spec.

## Decisions

Taken by the user on 2026-12-09 (binding; see the shared brief):

- D1. Audit and history move to Keen. Keen serves every registered package's history itself: it loops Keystone's `PackageRegistry`, adds `{prefix}/history` per package and a history MCP tool on each package's server. Only packages that emit audit hooks / `Auditable` events require Keen; Cortex does too.
- D2. `ReadActionEvent` stays in Keystone as a generic "read-only action" marker. Authorization stays in Keystone.
- D3. `CortexIntegration` moves to Cortex. Cortex pulls: its provider loops `PackageRegistry` and registers each package's MCP server and tools while `{key}.cortex.enabled` is on. Keystone gains generic hooks instead; no package has to require Cortex.
- D4. Cortex requires Keen and audits its own agent runs; its history is served by Keen like every package. Keen never requires Cortex (no cycle).
- D5. Release order: Keystone v3.0.0 first; Keen v3 requires `keystone ^3.0`; Cortex v3 requires `keystone ^3.0` and `keen ^3.0`.
- D6. `architecture/dependencies` in refactor-circus/standards is being rewritten (separate PR): require the sibling packages you integrate with, turn unwanted parts off in config, no `class_exists()`/`active()` guards or null seams for suite packages, and shared runtime only from the base package and only for generic helpers. This spec cites that rule for every departure from the current text.

Taken while shaping (unattended; open for spec review, see spec "Risks and open questions"):

- S1. MCP hooks live in one container singleton, `Mcp\McpHooks`, mirroring how `AuditHooks` worked, rather than static properties on `Server`/`Tool` (static state leaks between tests and Octane requests).
- S2. Tools added by the hook go inside a server's `ToolSearch` group when it has one, so they are found the same way as the server's own tools.
- S3. MCP requests keep any surface a caller explicitly entered (`Surface::entered()`), else `mcp`; this replaces the hard-coded `cortex` check.
- S4. `ConfigShape` simply stops checking `audit` and `cortex`; Keen and Cortex ship their own checks if they want them. No extension point.
- S5. The per-package history rule (`authorizeHistory()`) has no Keystone replacement; Keen offers its own registration keyed by package.

## Context

- No product docs in `docs/agent/product/` constrain this.
- Keystone v2.1.0 is the base: shared config pattern, `Package::flag()`, `Testing\ConfigShape`.
- The 2026-11-23 "drop the Atrium plugin hook" spec is the precedent for removing a suite-package name from Keystone and guarding it with an arch test plus a source string scan.
- Consumers of the removed API today (from `grep` across the workspace): `registerCortex()` in Atrium, Cortex, Foundry, Guardian, Impex, Keen, PennantPlus, Polycart, RingMaster, Roster, Showroom; `loadHistoryRoutes()` and a `ListHistoryTool` subclass in Cortex, Impex, Keen, PennantPlus, Polycart, Roster, Showroom; `authorizeHistory()` in Cortex, Impex, Keen, PennantPlus, Roster, Showroom; `AuditHooks` in Guardian, Keen, Polycart, Roster, Showroom; `Auditable` in Impex, Keen, PennantPlus, Polycart; `UnauditedActionEvent` in Keen, Roster, Showroom; `withoutHistory()` in Impex, Polycart, Roster, Showroom; `ConfigShape` everywhere. All of them stay on `^2.1` until migrated.
- No UI surface; no visuals.

## Standards

- `architecture/dependencies` — the reason for the release: the base package holds only generic helpers and names no suite package (current text plus the D6 rewrite).
- `architecture/public-api` — removals from documented extension points are breaking; the new hooks are documented registration methods on a service.
- `architecture/service-providers` — `PackageServiceProvider` helpers change (`registerCortex()`, `loadHistoryRoutes()` go); `KeystoneServiceProvider` bindings change.
- `architecture/container-bindings` — `McpHooks` is a singleton holding code-registered closures; `AuditTrail`/`AuditHooks` bindings go.
- `architecture/configuration` — the shared config shape `ConfigShape` checks loses `audit` and `cortex`.
- `data/value-objects` — `Package` loses fluent history state and gains read-only accessors.
- `http/routes` — another package's routes load inside a package's shared API group, named `{key}.`.
- `testing/arch-tests` — new arch rules: no `RefactorCircus\Keen`, `RefactorCircus\Cortex`, `Laravel\Ai` in `src/`.
- `testing/test-layers` — tests of moved code leave with the code; the hooks are tested at their own seam.
