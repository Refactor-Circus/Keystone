# Verification: Packages own their MCP tools

Date: 2026-12-18 · Result: PASS

| Check | Result | Detail |
| --- | --- | --- |
| Criterion 1: McpHooks has no tools hook | pass | tests/Unit/McpHooksTest.php "is a final class with only the text hooks public, and no tools hook" |
| Criterion 2: a server serves exactly its declared tools | pass | tests/Feature/ServerHooksTest.php "are exactly the declared tools on a plain server, whatever hooks are registered", "are exactly the declared tools behind a tool-search server, whatever hooks are registered" |
| Criterion 3: parity with laravel/mcp | pass | tests/Feature/ServerHooksTest.php "yields exactly what laravel/mcp yields when no hook is registered", "yields what laravel/mcp yields when every instructions hook answers null" (plain and tool search) |
| Criterion 4: instructions hook kept | pass | tests/Feature/ServerHooksTest.php "replaces the declared instructions with the first non-null answer…", "keeps the declared instructions when every callback answers null", "is reported, and the server serves its declared instructions", "keeps its tools and instructions and never asks the hooks" |
| Criterion 5: description hook kept | pass | tests/Unit/ToolDescriptionTest.php (unchanged, green); tests/Unit/McpHooksTest.php description cases |
| Criterion 6: McpTools on declared tools | pass | tests/Unit/TestingHelpersTest.php instance cases on AcmeServer/SearchServer/ToolSearchServer and the MapTool cases on PlainToolsServer/ToolSearchServer; no McpHooks import left |
| Criterion 7: Authorizer unchanged, docs explicit | pass | tests/Unit/AuthorizerTest.php "lets in only a signed-in model while authorization is on", "lets in guests too while authorization is off…"; docblocks in src/Auth/Authorizer.php, src/Packages/Package.php; tests/Feature/DocumentationTest.php "warns that turning authorization off does not make a surface safe for guests" |
| Criterion 8: stray HTTP requests fail | pass | tests/TestCase.php setUp(); tests/Unit/StrayRequestsTest.php |
| Criterion 9: README/AGENTS document remaining hooks | pass | tests/Feature/DocumentationTest.php "says a server serves exactly the tools it declares, and has no tools hook", "documents every extension hook in the readme", "shows one example adding a route and server instructions to every package" |
| Criterion 10: CHANGELOG breaking + UPGRADE 4.0 | pass | tests/Feature/DocumentationTest.php "records the removed tools hook as breaking for v4.0.0", "tells packages how to upgrade to 4.0" |
| Criterion 11 / Full gate | pass | `composer test`: PHPStan 0 errors, Pint passed, type coverage 100%, Pest 409 passed |
| Tasks | pass | every box ticked |
| Standards drift | pass | `vendor/bin/ringside check`: check passed |

## Failures
None.

## Impact (`ringside impact`, informational)

No consumer reached its tests; every install against the job failed.

- Known lock drift, unrelated: Atrium, Cortex, Dromedary, Foundry, Guardian, Impex, Keen, PennantPlus, Polycart, Roster, Showroom, Tarmac (locks pin `laravel/framework` 13.39 / `keen` 3.0.3 / `atrium` refs that no longer satisfy `^13.46` / `^3.1` on a partial update). RingMaster and Troupe have no `main` ref.
- Caused by this change: Almanac, Barker, BoxOffice, Callsheet, Heckler, Spotlight installed but failed `testbench package:purge-skeleton` while booting. Each pulls in released Keen 3.x, whose `AuditServiceProvider::boot()` calls the removed `McpHooks::tools()`. Expected until Keen drops the hook.
