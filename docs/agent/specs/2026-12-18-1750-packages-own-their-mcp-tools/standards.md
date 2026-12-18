# Standards for Packages own their MCP tools

| Standard | File | Source | Why it applies |
| --- | --- | --- | --- |
| architecture/dependencies | vendor/refactor-circus/standards/standards/architecture/dependencies.md | refactor-circus/standards@dev-main | Packages no longer extend each other's MCP servers with tools (draft "surfaces belong to their package") |
| architecture/public-api | vendor/refactor-circus/standards/standards/architecture/public-api.md | refactor-circus/standards@dev-main | A documented extension point is removed |
| http/authorization | vendor/refactor-circus/standards/standards/http/authorization.md | refactor-circus/standards@dev-main | `authorize()` and the 401/403 split rest on `Authorizer::authenticated()` |
| testing/test-layers | vendor/refactor-circus/standards/standards/testing/test-layers.md | refactor-circus/standards@dev-main | Test placement; the test base prevents stray HTTP requests |
