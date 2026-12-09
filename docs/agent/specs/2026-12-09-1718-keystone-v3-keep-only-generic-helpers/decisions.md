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
