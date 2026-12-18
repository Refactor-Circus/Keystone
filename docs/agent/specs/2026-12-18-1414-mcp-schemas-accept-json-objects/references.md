# References

| Location | Relevance | Pattern to borrow |
| --- | --- | --- |
| `src/Testing/StructuredSchema.php` | The check being fixed: `matchesAny()` and `objectViolations()` only understand PHP arrays | Keep its shape (static `violations()`, path-named messages); add the JSON normalisation in front |
| `src/Testing/McpTools.php` | Calls the check on both paths; the tool-search path decodes the envelope with `associative: true` | Read the envelope a second time with objects kept, for the check only |
| `vendor/laravel/mcp/src/Response.php` `structured()` | Encodes structured content with plain `json_encode`, so nested `stdClass` reaches the client as `{}` | Confirms the fix is Keystone's alone |
| `tests/Unit/StructuredSchemaTest.php` | Existing check tests built on `JsonSchemaTypeFactory` | `outputSchema()` helper for new cases |
| `tests/Unit/TestingHelpersTest.php`, `tests/Fixtures/Hooks/Mcp/Tools/InstanceHookTool.php` | `McpTools::call()` tests on a plain server (`AcmeServer`) and a tool-search server (`SearchServer`, instance added through `McpHooks`) | A fixture tool built with its answer, called as an instance on both servers |
| Callsheet `src/Domains/Address/Resources/AddressFormatResource.php`, `AddressCheckResource.php` (read-only) | The real keyed maps (`labels`, `errors`) declared `object()->required()` | The follow-up: emit `(object) $map` once Keystone ships the fix |
