# Spec review

## Pass 1 — scope/risk/testability

Fixed directly in `spec.md`:

- Segment names: all 28 listed names match Segment's e-commerce v2 spec; no spelling or casing change needed. Made the count, the "Order Cancelled" and lower-case "to"/"from" spellings explicit, and defined case names as `Str::studly()` of the value, with a test for it.
- Versioning (major risk): `composer.json` aliases `dev-main` to `2.1.x-dev`, so Spotlight's `^2.2` would not resolve against `main`. The spec now bumps the branch alias to `2.2.x-dev` and adds it to criterion 6. Tagging v2.2.0 stays outside this change.
- Spotlight fit: contract signatures, the actor then user then `auth()->user()` order and the `Concerns\TracksEvent`, `Enums\TrackedEventName` names match Spotlight criteria 3 and 4 and its Dependency section.
- Criterion 1: reflection test now covers return types, no parameters and no parent interfaces.
- Criterion 2: suffix rule made exact (`ActionEvent` first, then `Event`, one suffix). Added the empty-remainder fallback (`Event`, `ActionEvent` classes) and anonymous class behaviour. User resolution now says non-public properties are ignored and uninitialized typed properties are skipped without error, with tests. Type coverage (100%) noted.
- Criterion 4: example test overrides the trait's `trackAs()` and asserts the value.
- Criterion 5: "test or diff check" replaced by concrete tests (exact `require` keys, arch test, raw listeners).
- Folder choice: `src/Contracts` already holds event marker contracts; `Concerns` and `Enums` are new top-level folders. `ArchTest.php` has no folder restriction, so no conflict. The odd "planned top-level shape of `Models\Concerns`" wording is replaced with the facts.

Architectural questions: none. The folder and names are already fixed by the Spotlight spec.
