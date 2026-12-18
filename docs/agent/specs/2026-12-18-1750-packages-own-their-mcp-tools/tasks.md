# Tasks: Packages own their MCP tools

## Group 1: Servers serve only their declared tools
depends on: none
files: src/Mcp/McpHooks.php, src/Mcp/Server.php, src/Testing/McpTools.php, tests/Feature/ServerHooksTest.php, tests/Unit/McpHooksTest.php, tests/Unit/TestingHelpersTest.php, tests/Fixtures/Hooks/Mcp/PlainToolsServer.php, tests/Fixtures/Hooks/Mcp/ToolSearchServer.php, tests/Fixtures/Hooks/Mcp/Tools/AnswerTool.php, tests/Fixtures/Hooks/Mcp/Tools/InstanceHookTool.php, tests/Fixtures/Hooks/Mcp/Tools/HookTool.php, tests/Fixtures/Hooks/Mcp/Tools/ClashingProbeTool.php, tests/Fixtures/Hooks/Mcp/Tools/MapTool.php, tests/Fixtures/Hooks/HooksServiceProvider.php
criteria: 1, 2, 3, 4, 5, 6

- [ ] 1.1 Write tests: McpHooks public methods; declared-only tools on both server shapes with a stray registration attempt impossible; parity with laravel/mcp; instructions cases kept; McpTools on fixture servers declaring the tools
- [ ] 1.2 Remove `tools()`/`toolsFor()` and the merging in `Server::createContext()`; reword `McpTools`; replace hook fixtures
- [ ] 1.3 Run composer test:unit; all green

## Group 2: Authorization docs and stray requests
depends on: none
files: src/Auth/Authorizer.php, src/Packages/Package.php, tests/TestCase.php, tests/Unit/AuthorizerTest.php, tests/Unit/StrayRequestsTest.php
criteria: 7, 8

- [ ] 2.1 Write tests: `authenticated()` truth table with authorization on and off; an unfaked HTTP request fails the test
- [ ] 2.2 Docblocks on `Authorizer`, `authenticated()`, `Package::authorization()`, `authorizes()`; `Http::preventStrayRequests()` in `TestCase::setUp()`
- [ ] 2.3 Run composer test:unit; all green

## Group 3: Docs
depends on: 1, 2
files: README.md, CHANGELOG.md, UPGRADE.md, AGENTS.md, tests/Feature/DocumentationTest.php
criteria: 7, 9, 10, 11

- [ ] 3.1 Update DocumentationTest for the remaining hooks, the authorization warning, the v4 breaking entry and the upgrade section
- [ ] 3.2 README (Extension hooks, Authorization switch, class table), AGENTS.md hook list, CHANGELOG `Unreleased` Breaking, UPGRADE "4.0 from 3.x"
- [ ] 3.3 Run composer test; all green
