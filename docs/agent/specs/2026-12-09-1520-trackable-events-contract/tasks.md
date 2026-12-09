# Tasks: Trackable events contract

## Group 1: Trackable contract, TracksEvent trait and TrackedEventName enum
depends on: none
files: src/Contracts/Trackable.php, src/Concerns/TracksEvent.php, src/Enums/TrackedEventName.php, tests/Unit/TrackableTest.php, tests/Unit/TracksEventTest.php, tests/Unit/TrackedEventNameTest.php, tests/Fixtures/Tracking/**, tests/ArchTest.php, tests/Feature/TrackingSeamsTest.php, composer.json, README.md, CHANGELOG.md
criteria: 1, 2, 3, 4, 5, 6

- [x] 1.1 Write tests: Trackable signatures by reflection (criterion 1); TracksEvent name derivation incl. suffix rules, bare Event/ActionEvent and anonymous classes, empty properties, user resolution order incl. non-public, null, non-Authenticatable and uninitialized properties (criterion 2); exact TrackedEventName value list, uniqueness and studly case names (criterion 3); the README example class returns 'Order Completed' (criterion 4); composer require is exactly php + laravel/framework, no Keystone class uses Trackable besides the trait, no Trackable listener registered (criterion 5); README/CHANGELOG/branch alias assertions (criterion 6).
- [x] 1.2 Implement src/Contracts/Trackable.php, src/Concerns/TracksEvent.php (fully typed) and src/Enums/TrackedEventName.php.
- [x] 1.3 Update README ("What it provides" rows and a "Tracking seams" section with a checkout example and a pointer to refactor-circus/spotlight), CHANGELOG Unreleased entry, and composer.json extra.branch-alias dev-main to 2.2.x-dev.
- [x] 1.4 Run composer test; all green.
