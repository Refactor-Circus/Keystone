# MCP schemas accept JSON objects

## Goal

Package authors can answer an MCP tool with a keyed map that may be empty as a real JSON object (`{}`), and Keystone's output-schema check (`Testing\StructuredSchema`, `Testing\McpTools::call()`) accepts it, judging the output as the client receives it.

## Acceptance criteria

1. `StructuredSchema::violations()` accepts an empty JSON object for `type: object`, given as `(object) []`, `new stdClass`, `new ArrayObject([])` or a `JsonSerializable` that serialises to `{}`.
2. It accepts a non-empty map for `type: object` given as a keyed array, an `(object)` cast or an `ArrayObject`, and still validates its `properties` and `required` (an undeclared or missing key is reported by path).
3. Lists stay arrays: a list matches `type: array` and its `items` are validated; a JSON object (`{}` or a keyed map) does not match `type: array`.
4. Objects nest: maps and lists inside objects and lists are validated at every level, with paths such as `$.meta.labels` and `$.rows[0].errors`.
5. Backwards compatible: everything that passed before still passes, an empty PHP array `[]` still satisfies `type: object`, and existing messages for scalars (`expected string, got int`) are unchanged. A JSON object is reported as `object` in messages.
6. `McpTools::call()` accepts a tool answering `{}` maps on a plain server and on a tool-search server, and still fails a tool whose output breaks its schema on both.
7. On the tool-search path the check sees JSON objects as objects: a tool answering `{}` where its schema says `type: array` fails.
8. `McpTools::call()` fails a tool whose top-level `structuredContent` is not a JSON object, as the MCP tools spec requires.
9. README, the `StructuredSchema` and `JsonResource::schema()` docblocks and the CHANGELOG `Unreleased` section document that a keyed map that may be empty is emitted as `(object) $map`.

## Design

**`Testing\StructuredSchema`** (stays `final`, static-only):

- `violations(array $schema, mixed $value, string $path = '$'): array` keeps its signature. It normalises the value once to its JSON form (`json_decode(json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), associative: false, flags: JSON_THROW_ON_ERROR)`), then validates. In the JSON form a JSON object is a `stdClass` and a JSON array a PHP list.
- `object` matches a `stdClass`, or an empty PHP array (an empty PHP array encodes as `[]`, which PHP cannot tell apart from an empty map; kept for backwards compatibility).
- `array` matches a PHP list only (never a `stdClass`).
- `objectViolations()` reads the object's keys through `get_object_vars()`; required, declared and undeclared keys work as today.
- Messages name a JSON object `object`; anything else keeps `get_debug_type()`.
- Recursion happens on the already-normalised value (a private method), so the round trip runs once per call.

**`Testing\McpTools`**:

- Tool-search path: decode the envelope a second time with `associative: false` and pass `results[0]->structuredContent` to the check, so `{}` is not flattened to `[]`. The decoded-array copy still builds the returned `TestResponse`, unchanged.
- Both paths: `assertMatchesSchema()` takes `mixed`, asserts the content's JSON form is an object (`structuredContent must be a JSON object`), then asserts no violations.

**Docs**: README rows for `StructuredSchema`/`McpTools`, a short "Keyed maps" note with the `(object) $map` idiom, `JsonResource::schema()` docblock, CHANGELOG `Unreleased` → `Fixed`.

No new public class, method, config or event. No dependency change.

## Out of scope

- A runtime helper to mark maps: `(object) $map` is the native idiom and is already encoded as `{}` by laravel/mcp and Laravel's HTTP responses (decision 6 in `shape.md`).
- `additionalProperties` (value schemas for maps): Laravel's `JsonSchema` object type only writes `additionalProperties: false`; a follow-up if packages want map values typed.
- laravel/mcp's `Response::structured([])` refusing an empty top level: upstream.
- Changing Callsheet: its follow-up is recorded, not done here.

## Risks and open questions

- A consumer emitting `{}` (an object or `JsonSerializable`) where its schema says `type: array` passed on the tool-search path before (the decode flattened it) and now fails. That output was already wrong on the wire; `ringside impact` checks no dependent relies on it.
- Normalisation costs one JSON round trip per check; test-only code, negligible.
