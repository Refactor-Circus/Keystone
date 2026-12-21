# Standards for MCP schemas accept JSON objects

| Standard | File | Source | Why it applies |
| --- | --- | --- | --- |
| http/resources | vendor/refactor-circus/standards/standards/http/resources.md | refactor-circus/standards@dev-main | Keyed maps live in resources; the documented `(object)` idiom keeps HTTP and MCP payloads identical |
| data/value-objects | vendor/refactor-circus/standards/standards/data/value-objects.md | refactor-circus/standards@dev-main | `StructuredSchema` stays a static-only stateless helper |
| testing/test-layers | vendor/refactor-circus/standards/standards/testing/test-layers.md | refactor-circus/standards@dev-main | Check tests stay framework-free; `McpTools` paths are tested through fixture servers |
