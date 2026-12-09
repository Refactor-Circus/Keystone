# Trackable events contract — Shaping Notes

## Scope

Add the opt-in seam for product analytics to Keystone, beside the audit seams: a `Trackable` contract, a `TracksEvent` default trait and a `TrackedEventName` enum. The Spotlight package (workspace spec `2026-12-09-1449-spotlight-first-party-product-analytics`) records any dispatched `Trackable` event. Any package, including a future checkout package, opts in without depending on Spotlight. Without Spotlight, these are inert.

## Decisions

- D-001: the seam lives in Keystone, because no package may know another and Keystone is the shared base (Spotlight D-002; Atrium D-017). (User, 2026-12-09.)
- D-002: names are Segment e-commerce v2 spec strings, so Segment destinations need no mapping.
- D-003: the trait resolves the user from a public `actor` or `user` property holding an `Authenticatable`, then `auth()->user()`. Keystone action events commonly carry the acting user.

## Context

- Reference: Keystone `Contracts\UnauditedActionEvent`, `ReadActionEvent` (marker contracts on events) and README "Audit seams" (the seam-in-Keystone pattern).
- Consumer: Spotlight `EventCapture` listens on `Trackable::class`.

## Standards

- architecture/public-api: new public contract, trait and enum, documented in README "What it provides".
- architecture/dependencies: Keystone gains no dependency.
- architecture/naming: contract and enum names.
- data/value-objects: option sets as string-backed enums.
- testing/test-layers, testing/arch-tests: unit tests, arch preset still passes.
