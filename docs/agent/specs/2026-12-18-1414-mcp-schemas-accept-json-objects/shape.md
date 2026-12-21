# MCP schemas accept JSON objects — Shaping Notes

## Scope

A bug fix to Keystone's MCP output-schema check (`Testing\StructuredSchema`, used by `Testing\McpTools::call()`).

Reported by the Callsheet build (`docs/agent/standards-feedback.md` in the Callsheet v1 address-book job): a tool whose output holds a keyed map that may be empty (field labels, field errors, counts) cannot answer `{}`. A PHP empty array encodes as `[]`, and the obvious fix, `(object) $map`, fails the check with `expected object, got stdClass`. So packages ship `[]` where their schema says `type: object`, which is wrong per JSON Schema and confusing to clients.

Confirmed before designing:

- The rejection is Keystone's. `StructuredSchema::matchesAny()` accepts only PHP arrays for `object` (`is_array($value) && (! array_is_list($value) || $value === [])`), so `stdClass`, `ArrayObject` and any `JsonSerializable` object fail.
- On the tool-search path, `McpTools::call()` decodes the `execute_tools` envelope with `associative: true`, so a `{}` on the wire reaches the check as `[]`: the check cannot tell a JSON object from a JSON array there.
- laravel/mcp is not at fault for nested values: `Response::structured()` `json_encode`s the content as given, so a nested `stdClass` already reaches the client as `{}`. Its one limit, a top-level `Response::structured([])` throwing "Structured content cannot be empty", is upstream and out of scope (a tool's top level always has at least one key in practice).

Outcome: the check judges a tool's output as the client receives it (its JSON form). JSON objects, from keyed arrays, `stdClass`, `(object)` casts, `ArrayObject` or `JsonSerializable`, match `type: object`, empty ones included; JSON arrays match `type: array`. Backwards compatible for content that passes today.

## Decisions

Owner approved the work and asked for industry-standard options; every decision below was **decided during build, pending owner review**.

1. **Validate the wire form.** `StructuredSchema::violations()` first turns the value into its JSON form (`json_encode`, then `json_decode` with objects kept as `stdClass`) and validates that. This is what MCP and JSON Schema 2020-12 define conformance against, and it covers every PHP shape a resource might use without listing them.
2. **Keep `[]` valid for `type: object`.** PHP cannot tell an empty map from an empty list, so tools answering `[]` for an empty map today keep passing. The reverse is now strict: a JSON object (`{}`) does not satisfy `type: array`.
3. **Type names in messages are JSON's.** A JSON object is reported as `object` (was `array` for a keyed PHP array, `stdClass` for an object); scalars keep their PHP debug names (`int`, `string`, ...) so existing messages are unchanged.
4. **Integers by value.** Following JSON Schema 2020-12, a number with a zero fraction is an integer; the JSON round trip already gives that (`1.0` encodes as `1`).
5. **The tool-search path keeps objects.** `McpTools::call()` reads `structuredContent` for the check from the envelope with objects preserved, and asserts that the top level is a JSON object, as the MCP tools spec requires of `structuredContent`.
6. **No new runtime helper.** Marking a map is the native PHP idiom `(object) $map` (or `new ArrayObject($map)`); laravel/mcp and Laravel's HTTP responses already encode it as `{}`. A Keystone wrapper would be a one-line alias with no behaviour of its own, so the idiom is documented in the README and in `JsonResource::schema()` instead.

## Context

- Evidence: Callsheet worktree `../Callsheet--2026-12-18-1308-callsheet-v1-address-book`, `docs/agent/standards-feedback.md` (row on `(object)`), `AddressFormatResource` (`labels`), `AddressCheckResource` (`errors`), both `$schema->object()->required()`.
- MCP tools spec: `structuredContent` is a JSON object that must conform to the tool's `outputSchema`.
- JSON Schema 2020-12: `type: object` means a JSON object, `type: array` a JSON array, `type: integer` any number with a zero fraction.
- Product docs: `docs/agent/product/` is empty; nothing to align with beyond the Keystone role in `CLAUDE.md` (generic helpers, names no suite package).
- No visuals: no UI surface.

## Standards

- `http/resources`: resources are the payload for every surface, and the keyed maps at issue live in resources; the documented `(object)` idiom must keep HTTP and MCP payloads identical.
- `data/value-objects`: `StructuredSchema` is a static-only stateless helper; the change keeps it so.
- `testing/test-layers`: the check is framework-free (`tests/Unit/StructuredSchemaTest.php`); the `McpTools` paths need Testbench and fixture servers (`tests/Unit/TestingHelpersTest.php`, as today).
