Risk: high

## What changed
- Contract: new `Contracts\Trackable` interface (`trackAs`, `trackProperties`, `trackUser`), extending nothing.
- Trait: new `Concerns\TracksEvent` implements all three. It derives the name from the class basename (strips `ActionEvent`, then `Event`, then headlines it). It returns `[]` for properties. It resolves the user from a public `actor`, then a public `user`, then `auth()->user()`, then null.
- Enum: new `Enums\TrackedEventName` with the 28 Segment e-commerce v2 names.
- Package metadata: `composer.json` `branch-alias.dev-main` goes from `2.1.x-dev` to `2.2.x-dev`. The README gains a "Tracking seams" section and table rows, and the CHANGELOG gains an Unreleased entry.
- Tests: new unit, feature and arch tests plus fixtures.

## Why
Any suite package should be able to mark events for product analytics without depending on an analytics package. Spotlight records them, and without Spotlight they cost nothing (ticket #18). The class names are fixed because the Spotlight spec imports them. The alias bump lets Spotlight constrain to `^2.2`. Tagging v2.2.0 is left until after merge. The spec is pure PHP, with no provider or config change, and Keystone dispatches and listens to nothing.

## Look at
- `src/Contracts/Trackable.php:20`: the new public contract. Spotlight and every consumer will depend on these three signatures.
- `src/Concerns/TracksEvent.php:52`: the `trackUser` reflection logic. It skips non-public, static and uninitialized properties, and falls back to `auth()->user()`.
- `src/Concerns/TracksEvent.php:24`: suffix stripping and the anonymous-class handling in `trackAs`.
- `src/Enums/TrackedEventName.php:12`: the spelling and case of the 28 values, which must match Segment exactly.
- `composer.json:108`: the branch-alias bump.

## Tested
- Criterion 1 (interface shape): `tests/Unit/TrackableTest.php`.
- Criterion 2 (trait name, properties, user): `tests/Unit/TracksEventTest.php`, using the fixtures in `tests/Fixtures/Tracking`.
- Criterion 3 (enum values, uniqueness, studly case names): `tests/Unit/TrackedEventNameTest.php`.
- Criterion 4 (README example returns 'Order Completed'): `tests/Feature/TrackingSeamsTest.php`.
- Criterion 5 (no new dependencies, no listener for `Trackable`, no other class uses it): `TrackingSeamsTest` and `tests/ArchTest.php`.
- Criterion 6 (README, CHANGELOG, branch-alias): `TrackingSeamsTest`.
- Gate round 1 passed: 218 tests, type coverage 100%, phpstan and pint clean.

## Risks
- This is a new public contract. Its signatures are hard to change after release, and Spotlight depends on them.
- Segment may add names later. The enum can grow in minor versions, and `trackAs()` can return any string.
- `trackUser` uses reflection on every call. This is fine for event volume, but it is a small cost.
- No findings are left open, and no consumer package is broken, because the change is additive. Nits: 1. The alias bump means `dev-main` stops satisfying `^2.1` constraints that expect the old alias. The spec accepts this.
