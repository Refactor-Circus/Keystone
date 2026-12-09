# Decisions

## D-001: Where do the generic MCP hooks live?
- Choice: `McpHooks`, a final class bound with `singletonIf` (tools, instructions, description hooks), so nothing leaks between tests or Octane requests.
- Rationale: user chose the recommended option (the surface one after Cortex's in-process tool calls were explained).
- Date: 2026-12-09
- Raised by: shaping

## D-002: What replaces `Package::authorizeHistory()`?
- Choice: Keen registers per-package history rules (e.g. `Keen::authorizeHistory('roster', fn)`); Keystone keeps nothing for it.
- Rationale: user chose the recommended option (the surface one after Cortex's in-process tool calls were explained).
- Date: 2026-12-09
- Raised by: shaping

## D-003: How does an MCP request keep an outer surface such as `cortex`?
- Choice: `Surface::entered() ?? 'mcp'`: any surface already entered wins, otherwise `mcp`. Keystone no longer names Cortex.
- Rationale: user chose the recommended option (the surface one after Cortex's in-process tool calls were explained).
- Date: 2026-12-09
- Raised by: shaping

## D-004: Where do hook tools go on a tool-search server?
- Choice: Inside the `ToolSearch` group.
- Rationale: user chose the recommended option (the surface one after Cortex's in-process tool calls were explained).
- Date: 2026-12-09
- Raised by: shaping

## D-005: Add `PackageRegistry::each()`?
- Choice: Yes; it also catches packages registered later.
- Rationale: user chose the recommended option (the surface one after Cortex's in-process tool calls were explained).
- Date: 2026-12-09
- Raised by: shaping

## D-006: ConfigShape's audit and cortex sections?
- Choice: Dropped; Keen and Cortex check their own config.
- Rationale: user chose the recommended option (the surface one after Cortex's in-process tool calls were explained).
- Date: 2026-12-09
- Raised by: shaping

## D-007: Hook tool name clashes with a declared tool or another hook tool?
- Choice: Skip the hook tool (first wins: declared tools, then hooks in registration order) and report the clash through `report()`; never throw.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: spec review

## D-008: A hook callback throws during createContext() or description()?
- Choice: Catch it, `report()` it, and continue with the declared tools, instructions or description.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: spec review

## D-009: `routeMiddleware()` with a non-list config value?
- Choice: Strict: use `routes.middleware` only when it is a list of strings, else `['api','auth:api']`.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: spec review

## D-010: Test the documentation criteria?
- Choice: All of 21-24 are asserted in `tests/Feature/DocumentationTest.php` with fixed strings.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: spec review
