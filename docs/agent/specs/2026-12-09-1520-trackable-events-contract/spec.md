# Trackable events contract

Ticket: [#18](https://github.com/Refactor-Circus/Keystone/issues/18)

## Goal

Let any suite package mark events for product analytics without depending on an analytics package. Spotlight records them; without Spotlight, they cost nothing.

## Acceptance criteria

1. `RefactorCircus\Keystone\Contracts\Trackable` is an interface with:
   - `trackAs(): string`
   - `trackProperties(): array` (`array<string, mixed>`)
   - `trackUser(): ?\Illuminate\Contracts\Auth\Authenticatable`

   It extends nothing, so it can be added to any event class. A test asserts, by reflection, that it is an interface with exactly these three methods and their parameter-less signatures and return types (`string`, `array`, `?Authenticatable`), and that it has no parent interfaces.
2. `RefactorCircus\Keystone\Concerns\TracksEvent` is a trait implementing all three methods, fully typed (the suite runs type coverage at 100%). Unit-tested with fixture classes that implement `Trackable` and use the trait:
   - **Name.** `trackAs()` returns the class basename with one trailing suffix removed, then `Str::headline()`. `ActionEvent` is tried first, then `Event`, so `CheckoutCompletedActionEvent` gives "Checkout Completed", `ProductViewedEvent` gives "Product Viewed", and `OrderShipped` gives "Order Shipped". When removing the suffix would leave nothing (a class named `Event` or `ActionEvent`), the full basename is headlined instead. For an anonymous class the test asserts only that `trackAs()` returns a non-empty string without throwing.
   - **Properties.** `trackProperties()` returns `[]`.
   - **User.** `trackUser()` returns, in order: a public `actor` property holding an `Authenticatable`, then a public `user` property holding one, then `auth()->user()`, then `null`. Tested for each step, including a non-`Authenticatable` `actor` being skipped (falls through to `user`), a `null` `actor`, and an `actor` that is a non-public (private or protected) property being ignored. An uninitialized typed public property (for example a promoted property not yet set) is skipped without an error.
3. `RefactorCircus\Keystone\Enums\TrackedEventName` is a string-backed enum whose values are exactly the Segment e-commerce v2 event names:
   - Products Searched, Product List Viewed, Product List Filtered
   - Promotion Viewed, Promotion Clicked
   - Product Clicked, Product Viewed, Product Added, Product Removed
   - Cart Viewed
   - Checkout Started, Checkout Step Viewed, Checkout Step Completed, Payment Info Entered
   - Order Completed, Order Updated, Order Refunded, Order Cancelled
   - Coupon Entered, Coupon Applied, Coupon Denied, Coupon Removed
   - Product Added to Wishlist, Product Removed from Wishlist, Wishlist Product Added to Cart
   - Product Shared, Cart Shared, Product Reviewed

   That is 28 cases, checked against Segment's e-commerce v2 spec (spelling matters: "Order Cancelled" has two l's, "Products Searched" is plural, the wishlist names use "to" and "from" in lower case). Case names are `Str::studly()` of the value, so `OrderCompleted` has the value 'Order Completed' and `ProductAddedToWishlist` has 'Product Added to Wishlist'. A test asserts the exact ordered value list (28 entries), that values are unique, and that every case name equals `Str::studly($case->value)`.
4. A trait user can return an enum value: `trackAs()` documented with `return TrackedEventName::OrderCompleted->value;`. The README example compiles (asserted by a test that defines the example class, overriding `trackAs()` over the trait's, and checks it returns 'Order Completed').
5. Keystone gains no new dependency: a test asserts `composer.json` `require` has exactly the keys `php` and `laravel/framework` at their current constraints. Nothing in Keystone listens to or dispatches `Trackable`: an arch test asserts that no class in `RefactorCircus\Keystone` uses `Trackable` except `Concerns\TracksEvent` (if it references it), and `Event::getRawListeners()` has no `Trackable::class` key after boot.
6. The README "What it provides" table lists the three, and a new "Tracking seams" section beside "Audit seams" explains opting in, with a checkout example and a pointer to refactor-circus/spotlight. CHANGELOG has an Unreleased "Added" entry. `composer.json` `extra.branch-alias.dev-main` becomes `2.2.x-dev` (see Design). `composer test` passes, including the arch tests and type coverage.

## Design

- `src/Contracts/Trackable.php` (beside the existing event marker contracts such as `UnauditedActionEvent`), `src/Concerns/TracksEvent.php` and `src/Enums/TrackedEventName.php`. `Concerns` and `Enums` are new top-level folders (Keystone has only `Models\Concerns` today). The names are fixed by the Spotlight spec, which imports them. Nothing in `tests/ArchTest.php` restricts folders: the preset and strict-types rules apply to the new files, and the `atrium` text check forbids that word in `src`.
- Pure PHP: no service provider change, no config.
- Released as the next minor version (2.2.0), so Spotlight can constrain to `^2.2`. Current tag is v2.1.0 and `dev-main` is aliased `2.1.x-dev`, which would not satisfy `^2.2`, so this change bumps `extra.branch-alias.dev-main` to `2.2.x-dev`. The CHANGELOG Unreleased compare link stays on `v2.1.0...main`. Tagging v2.2.0 happens after merge and is not part of this change.

## Out of scope

Recording, storage or delivery (Spotlight); making any existing Keystone event `Trackable`; other packages' events.

## Risks and open questions

- Segment may add names later. The enum can grow in minor versions, and apps can always return any string from `trackAs()`.
