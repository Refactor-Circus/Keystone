# Build: Trackable events contract

## Group 1

Trackable contract, TracksEvent trait and TrackedEventName enum.

### Files

- `src/Contracts/Trackable.php`: interface, extends nothing; `trackAs(): string`, `trackProperties(): array` (`array<string, mixed>`), `trackUser(): ?Authenticatable`.
- `src/Concerns/TracksEvent.php`: fully typed trait. `trackAs()` strips one trailing `ActionEvent` (tried first) or `Event` from the class basename and headlines it, keeping the full basename when nothing would remain; for an anonymous class it uses the name PHP gives it before `@anonymous` (its parent or first interface). `trackProperties()` is `[]`. `trackUser()` reads public, non-static, initialized `actor` then `user` properties through `ReflectionObject`, returns the first `Authenticatable`, else `auth()->user()` (null for a guest).
- `src/Enums/TrackedEventName.php`: string-backed, the 28 Segment e-commerce v2 names in spec order, case names `Str::studly()` of the values.
- `tests/Fixtures/Tracking/`: name fixtures (`CheckoutCompletedActionEvent`, `ProductViewedEvent`, `OrderShipped`, `Event`, `ActionEvent`, `CalendarEventEvent`), user fixtures (`ActorOrUserEvent`, `PrivateActorEvent`, `ProtectedActorEvent`, `PromotedActorEvent`) and `Readme/CheckoutCompletedActionEvent` (the README example, verbatim).
- `tests/Unit/TrackableTest.php`, `tests/Unit/TracksEventTest.php`, `tests/Unit/TrackedEventNameTest.php`, `tests/Feature/TrackingSeamsTest.php`.
- `tests/ArchTest.php`: no class in `RefactorCircus\Keystone` uses `Trackable` except `Concerns\TracksEvent` (test namespace ignored, its fixtures implement it).
- `README.md`: three "What it provides" rows and a "Tracking seams" section right after "Audit seams", with the checkout example and a pointer to refactor-circus/spotlight.
- `CHANGELOG.md`: Unreleased "Added" entry (compare link unchanged on `v2.1.0...main`).
- `composer.json`: `extra.branch-alias.dev-main` is `2.2.x-dev`.
- `tests/Feature/DocumentationTest.php` (outside the group's list): removed the `aliases the main branch to 2.1.x-dev` test, which the alias bump breaks; `TrackingSeamsTest` asserts `2.2.x-dev` instead.

### Tests

- Criterion 1: reflection on `Trackable` (interface, no parents, exactly three parameter-less methods with `string`, `array`, `?Authenticatable` returns).
- Criterion 2: suffix rules, one suffix only, bare `Event` / `ActionEvent`, anonymous class; empty properties; user order actor, user, signed-in user, null, with non-`Authenticatable`, null, private, protected and uninitialized promoted properties.
- Criterion 3: exact ordered value list, 28 unique values, case name equals `Str::studly($value)`.
- Criterion 4: README example class returns 'Order Completed', and the README block contains the fixture's imports and class verbatim.
- Criterion 5: `composer.json` `require` is exactly `php ^8.5` and `laravel/framework ^13.35`; arch rule above; `Event::getRawListeners()` has no `Trackable::class` key.
- Criterion 6: README table rows, section placement and content, CHANGELOG Unreleased entry, branch alias.
- Pint and PHPStan pass on the new files; the full `composer test` run is left to the gate.

### Deviations

- Touched `tests/Feature/DocumentationTest.php`, outside the group's file list, to drop its stale `2.1.x-dev` alias assertion.

### Retry

- Reviewed the committed group 1 work against criteria 1 to 6: every task was already done, so no code changed. Pint and PHPStan pass; the full `composer test` run is left to the gate.
