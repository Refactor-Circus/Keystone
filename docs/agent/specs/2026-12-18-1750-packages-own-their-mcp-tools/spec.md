# Packages own their MCP tools

## Goal
A package's MCP server serves exactly the tools it declares: no other package can add tools to it. Suite packages and their hosts can read a server's tool list from its class alone, and the docs say plainly what turning authorization off does and does not protect.

## Acceptance criteria
1. `Mcp\McpHooks` has no `tools()` or `toolsFor()` method; its public methods are exactly `instructions`, `instructionsFor`, `description` and `descriptionFor`.
2. A package's server (plain and tool-search) lists and searches exactly its declared tools, whatever is registered on `McpHooks`, and `createContext()` leaves the declared list untouched.
3. With no instructions hook answering, `Server::createContext()` yields exactly what laravel/mcp's yields, for plain and tool-search servers.
4. The `instructions()` hook still replaces a package server's instructions (first non-null answer, registration order); a throwing callback is reported and the declared instructions served; a server no package owns never asks the hooks.
5. The `description()` hook still replaces a Keystone tool's description, unchanged.
6. `Testing\McpTools::call()` calls a declared tool given as a class string or an instance, on plain and tool-search servers, with the output schema checked; its tests add no tools through hooks.
7. `Authorizer::authenticated()` is unchanged: true for a signed-in model either way, false for a guest when authorization is on, true for a guest when it is off. Its docblock, `Package::authorizes()`, `Package::authorization()` and the README's "Authorization switch" say that turning authorization off does not make a surface safe for guests: the route middleware is the only authentication.
8. The test base calls `Http::preventStrayRequests()`, so a test making an unfaked HTTP request fails.
9. README documents the remaining hooks only (no `tools(`, no hook-tool example or clash rule) and states that a server serves exactly its declared tools; AGENTS.md's hook list matches.
10. CHANGELOG `Unreleased` has a `### Breaking` entry naming `McpHooks::tools()` and `McpHooks::toolsFor()`, released as v4.0.0; UPGRADE.md has an "Upgrading to 4.0 from 3.x" section telling a package that added tools through the hook to have each owning package declare them, and telling readers of `toolsFor()` to read `Package::tools()`.
11. `composer test` passes (lint, PHPStan, type coverage, Pest).

## Design
- `src/Mcp/McpHooks.php`: drop the `$tools` list, `tools()` and `toolsFor()`; docblock covers instructions and descriptions only and says tools are not hookable.
- `src/Mcp/Server.php`: `createContext()` resolves the package, builds the parent context, then applies `hookInstructions()`. Drop `hookTools()`, `withHookTools()`, `toolName()` and their imports. Class docblock: "A server serves exactly the tools it declares."
- `src/Testing/McpTools.php`: docblock drops the hook wording; behaviour unchanged.
- `src/Auth/Authorizer.php`, `src/Packages/Package.php`: docblocks only (decision 3 in `shape.md`).
- `tests/TestCase.php`: `setUp()` calls `Http::preventStrayRequests()`.
- Tests: `ServerHooksTest` keeps instructions/unowned/parity cases and adds a declared-tools-only case; `McpHooksTest` drops tools cases; `TestingHelpersTest` uses new fixture servers `tests/Fixtures/Hooks/Mcp/PlainToolsServer.php` and `ToolSearchServer.php` declaring `MapTool` and `AnswerTool` (renamed from `InstanceHookTool`), bound per test through the container. `HookTool` and `ClashingProbeTool` fixtures are deleted.
- No new public API.

## Out of scope
- Cross-package routes (`loadApiRoutesFrom($routes, $package)`, `PackageRegistry::each()`): unchanged; a follow-up if the surfaces standard extends to them.
- Editing Cortex or Keen; changing the `dev-main` branch alias; tagging a release.
- Any behaviour change to `Authorizer`.

## Risks and open questions
- Cortex (`PackageIntegration::hookTools()`) and Keen (`AuditServiceProvider` history tool) call the removed methods and break against this branch until they change; `ringside impact` is expected to show it.
- Decisions in `shape.md` are pending owner review.
