# Upgrade Guide

## Upgrading to 4.0 from 3.x

Keystone 4.0 removes cross-package tool injection: a package's MCP server serves exactly the tools it declares.

| 3.x | 4.0 |
| --- | --- |
| `McpHooks::tools($callback)` adding a tool to every package's server | Removed. Ship the tool as a class; the package that owns the server declares it in its own `TOOLS`. |
| `McpHooks::toolsFor($package)` reading the hooked tools | Removed. Read a package's tools with `Package::tools()` (its server's `TOOLS`). |
| `McpHooks::instructions()`, `McpHooks::description()` | Unchanged. |

### Steps

1. Require `refactor-circus/keystone ^4.0`.
2. A package that added tools through `McpHooks::tools()`: drop the call, and let the package that owns the server declare the tool (behind its own config flag, when it is optional) instead.
3. A package that read `McpHooks::toolsFor()`: read `Package::tools()` instead; it now holds every tool the server serves.
4. Tests that hooked a tool onto a server to call it: declare it on a fixture server, and call it with `McpTools::call()` as before.
5. Check every package that turns authorization off: `authorization.enabled = false` does not make a surface safe for guests. Keep an authentication middleware such as `auth:api` on its routes and web MCP server.

## Upgrading to 3.0 from 2.x

Keystone 3.0 keeps only generic helpers. Audit and history move to Keen v3, and the Cortex integration moves to Cortex v3; both reach every package through the extension hooks described in the README. Keen v3 and Cortex v3 move first; every other suite package stays on `^2.1` until it follows these steps.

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
| `routes.middleware` as a single string or a keyed array, cast to an array | Must be a list of strings; any other value falls back to `api`, `auth:api`. |

### Steps

1. Require `refactor-circus/keystone ^3.0`.
2. Drop the `registerCortex()` and `loadHistoryRoutes()` calls from the package's main service provider's `boot()`.
3. Drop the `ListHistoryTool` subclass from `TOOLS` on the package's MCP server, delete the class, and drop any `withoutHistory()` call.
4. Move `authorizeHistory()` to Keen: register the rule before the history route goes live. Keystone 3.0 carries no history rule over, and Keen's default must be deny when no rule is registered, so a package that skips this step serves no history rather than an unguarded one.
5. Switch the audit imports to Keen: `Audit\*` and `Contracts\UnauditedActionEvent` keep their names in Keen v3's namespace.
6. Add Keen: require `refactor-circus/keen ^3.0` when the package emits audit hooks or `Auditable` events. A package that does neither needs no Keen requirement.
7. Keep the `audit` and `cortex` sections of the config: Keen and Cortex read them. `ConfigShape` no longer checks them and ignores them wherever they sit.
8. MCP requests made inside a caller's `Surface::using()` or after `Surface::enter()` now record that surface instead of `mcp`. Pair every `enter()` with `leave()`, and prefer `using()`.
9. Make `routes.middleware` a list of strings, such as `['api', 'auth:sanctum']`. 2.x cast a single string or a keyed array to an array; 3.0 ignores any value that is not a list of strings and applies the default `api`, `auth:api` instead, with no error.
