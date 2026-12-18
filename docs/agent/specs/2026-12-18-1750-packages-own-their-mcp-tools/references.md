# References

| Location | Relevance | Pattern to borrow |
| --- | --- | --- |
| `src/Mcp/Server.php` | `createContext()` merges hook tools into the declared list for one context | Keep the package lookup and the instructions override; drop the rest |
| `src/Mcp/McpHooks.php` | `tools()`/`toolsFor()` beside `instructions()`/`description()` | Keep the shape of the two text hooks unchanged |
| `src/Testing/McpTools.php` | Docblock promises hook-tool calls | Keep the instance path; reword |
| `tests/Feature/ServerHooksTest.php`, `tests/Unit/McpHooksTest.php` | Cover hook tools, clashes and the throwing tools callback | Keep the instructions, unowned-server and laravel/mcp-parity cases; add "a server serves exactly its declared tools" |
| `tests/Unit/TestingHelpersTest.php` | Adds `InstanceHookTool` and `MapTool` to servers through `McpHooks::tools()` | Declare them on fixture servers instead |
| `src/Auth/Authorizer.php`, `src/Packages/Package.php` (`authorizes()`), `src/Http/Requests/Request.php`, `src/Mcp/Requests/Request.php` | `authenticated()` and the authorization switch | Docblocks state the middleware dependency |
| `docs/agent/specs/2026-12-09-1718-keystone-v3-keep-only-generic-helpers/` | The last breaking Keystone spec | CHANGELOG/UPGRADE layout for a major |
| `../Standards--package-owned-surfaces` (uncommitted, read-only) | Draft standard behind this change | Wording: "surfaces belong to their package"; text hooks excepted |
| `../Cortex/src/Domains/Integration/Support/PackageIntegration.php` (read-only) | Calls `toolsFor()` | Follow-up for Cortex |
| `../Keen/src/Domains/Audit/AuditServiceProvider.php` (read-only) | Calls `McpHooks::tools()` | Follow-up for Keen |
