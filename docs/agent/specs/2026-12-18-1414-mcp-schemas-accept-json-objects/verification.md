# Verification: MCP schemas accept JSON objects

Date: 2026-12-18 · Result: PASS

| Check | Result | Detail |
| --- | --- | --- |
| Criterion 1: empty JSON object in every PHP shape matches `object` | pass | tests/Unit/StructuredSchemaTest.php "accepts an empty JSON object for an object, whatever PHP shape it comes in" (cast, stdClass, ArrayObject, JsonSerializable, `[]`) |
| Criterion 2: non-empty map matches `object`, keys still checked | pass | tests/Unit/StructuredSchemaTest.php "accepts a non-empty map for an object and still checks its declared keys" |
| Criterion 3: lists stay arrays; an object where a list is declared fails | pass | tests/Unit/StructuredSchemaTest.php "keeps lists as arrays and refuses an object where a list is declared" |
| Criterion 4: nested maps and lists checked with paths | pass | tests/Unit/StructuredSchemaTest.php "checks maps and lists nested at every level, naming each path" |
| Criterion 5: backwards compatible, scalar messages unchanged | pass | the two pre-existing StructuredSchemaTest tests and every McpTools test pass unchanged; `[]` dataset in criterion 1; `got object` in criterion 3 test |
| Criterion 6: `{}` maps pass on plain and tool-search servers; breaks still fail | pass | tests/Unit/TestingHelpersTest.php "accepts a tool answering JSON objects, empty ones included, on a plain and a tool-search server", "fails a tool whose output breaks its schema on either server, objects and lists kept apart" |
| Criterion 7: tool-search path keeps `{}` as an object | pass | tests/Unit/TestingHelpersTest.php "fails a tool whose output breaks its schema on either server..." dataset "an object for a list" on SearchServer; empty-map dataset asserts the text `{"labels":{},"tags":[]}` on SearchServer |
| Criterion 8: non-object top level fails | pass | tests/Unit/TestingHelpersTest.php "fails a tool whose structured content is not a JSON object" |
| Criterion 9: documented | pass | README "Keyed maps" section and `Testing\StructuredSchema` row; `JsonResource::schema()` docblock; `StructuredSchema` class docblock; CHANGELOG Unreleased → Fixed |
| Tasks | pass | every box in tasks.md ticked |
| Full gate | pass | `composer test`: PHPStan 0 errors, Pint passed, type coverage 100%, Pest 411 passed |
| Standards drift | pass | `vendor/bin/ringside check`: check passed |

## Impact (`ringside impact`)

Passed against the job: Almanac (6), Barker (11), BoxOffice (11), Callsheet main (11), Heckler (6), Spotlight (728).

Not run, for reasons outside this change (the consumer could not be installed or checked out against any Keystone job):

- Cortex, Keen, Polycart, Roster, Showroom: lock pins `laravel/framework` v13.39.0, Keystone main already requires `^13.46`.
- Atrium, Foundry, Guardian: partial update cannot move their locked Keystone alias to `dev-main`.
- Dromedary, Tarmac: lock pins `refactor-circus/keen` v3.0.3, composer.json requires `^3.1`.
- Impex, PennantPlus: a private dependency has no repository in their manifest.
- RingMaster, Troupe: no `main` branch to make a worktree from.

## Notes

- Built inline rather than by the `ring-master-implementer` subagent (two small groups, run in sequence in the job worktree).
- Spec review was skipped: the owner approved the work up front; decisions are recorded in shape.md as decided during build, pending owner review.
- The job worktree's install used a regenerated `composer.local.json` (`composer local:update`): the main checkout's local manifest predates the `laravel/passport` requirement, so `ringside worktrees --setup` alone left Passport out and the workbench failed to boot.
