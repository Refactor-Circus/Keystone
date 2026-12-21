# Tasks: MCP schemas accept JSON objects

## Group 1: StructuredSchema judges the JSON form
depends on: none
files: src/Testing/StructuredSchema.php, tests/Unit/StructuredSchemaTest.php
criteria: 1, 2, 3, 4, 5

- [x] 1.1 Write tests: empty object in every PHP shape, non-empty map (keyed array, cast, ArrayObject) with properties/required, list vs object for `type: array`, nesting with paths, `[]` still an object, message type names
- [x] 1.2 Normalise the value to its JSON form once, match `object`/`array` on it, read object keys through `get_object_vars()`, name objects `object` in messages
- [x] 1.3 Run composer test:unit; all green

## Group 2: McpTools checks objects on both paths, and the docs
depends on: 1
files: src/Testing/McpTools.php, tests/Unit/TestingHelpersTest.php, tests/Fixtures/Hooks/Mcp/Tools/MapTool.php, src/Http/Resources/JsonResource.php, README.md, CHANGELOG.md
criteria: 6, 7, 8, 9

- [x] 2.1 Write tests: a fixture tool answering `{}` maps passes on the plain and tool-search servers, a schema break still fails on both, `{}` against `type: array` fails on the tool-search path, a list top level fails
- [x] 2.2 Decode the tool-search envelope with objects kept for the check; `assertMatchesSchema()` takes `mixed` and asserts a JSON object top level
- [x] 2.3 Document `(object) $map` in README, `JsonResource::schema()` and CHANGELOG `Unreleased`
- [x] 2.4 Run composer test:unit; all green
