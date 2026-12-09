# Spec review

## Round 1

Revised `spec.md`; no open question was resolved. Changes and reasons:

- Goal: added one sentence naming the supporting additions (route loading for another package, registry iteration, surface preservation, testing helper) so every criterion maps to a goal.
- Criterion 3: replaced "binds exactly" with testable assertions (bound after boot, pre-bound stub survives, same `McpHooks` instance, string check that removed audit abstracts are not bound).
- Criterion 5: stated the reword is mandatory; scan also covers `config/` and `stubs/`.
- Criteria 1, 6: named `tests/Unit/PackageFilesTest.php`. Criterion 7: the check is an empty git diff in the verify step.
- Criteria 9, 10: explicit class-string and instance cases; confirm laravel/mcp accepts instances at the lowest supported version.
- Criterion 11 and Design: a tools callback that throws must leave declared `$tools` intact; `toolsFor()` is computed before touching `$this->tools`, swap and restore sit inside `try`/`finally`. Whether the exception propagates stays open.
- Criteria 15, 16: added edge cases (nested `using()`, `leave()`, throwing closure, new instance, route-name/console only) and a no-leak case.
- Criterion 17: `routePrefix()` now matches today's rule (`is_string()`, so `''` is honoured). `routeMiddleware()` non-list handling stays open.
- Criterion 18: named fixtures (`acme`, existing `Bare`, a `routes.enabled` false package), faked cached routes via `routesAreCached()`, added the `routes.prefix => ''` test.
- Criterion 19: callback order, re-entrant register, re-register case, capture-the-key guidance.
- Criterion 21: exact tokens DocumentationTest must find, plus required warnings. Criteria 22-24 got no test because whether to test them is an open question.
- Criterion 23: history rule registered before the route goes live; Keen defaults to deny.
- Criterion 25: added both Acme fixtures and a criterion-to-test-file mapping. Criterion 26: `--prefer-lowest` run.
- Risks: replaced the six "Open design questions" with pointers to D-001..D-006; added per-request hook cost, leaked `enter()`, history authorization hand-off and stale package risks; listed the genuinely open items.

Not done: memoizing `descriptionFor()` (documentation only); tests for criteria 22-24 (open question).
