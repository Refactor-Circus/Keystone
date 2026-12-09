# Trackable events contract

Ticket: [#18](https://github.com/Refactor-Circus/Keystone/issues/18)

## Goal

Let any suite package mark events for product analytics without depending on an analytics package. Spotlight records them; without Spotlight, they cost nothing.

## Acceptance criteria

1. `RefactorCircus\Keystone\Contracts\Trackable` is an interface with:
   - `trackAs(): string`
   - `trackProperties(): array` (`array<string, mixed>`)
   - `trackUser(): ?\Illuminate\Contracts\Auth\Authenticatable`

   It extends nothing, so it can be added to any event class. A test asserts the method signatures by reflection.
2. `RefactorCircus\Keystone\Concerns\TracksEvent` implements all three methods. Unit-tested with fixture classes:
   - **Name.** `trackAs()` returns the class basename with a trailing `ActionEvent` or `Event` removed, then `Str::headline()`. For example, `CheckoutCompletedActionEvent` gives "Checkout Completed", `ProductViewedEvent` gives "Product Viewed", and `OrderShipped` gives "Order Shipped".
   - **Properties.** `trackProperties()` returns `[]`.
   - **User.** `trackUser()` returns, in order: a public `actor` property holding an `Authenticatable`, then a public `user` property holding one, then `auth()->user()`, then `null`. Tested for each step, including a non-`Authenticatable` `actor` being skipped.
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

   Case names are the StudlyCase of the value, so `OrderCompleted` has the value 'Order Completed'. A test asserts the exact value list.
4. A trait user can return an enum value: `trackAs()` documented with `return TrackedEventName::OrderCompleted->value;`. The README example compiles (asserted by a test that defines the example class and checks `trackAs()`).
5. Keystone gains no new dependency: `composer.json` `require` is unchanged (test or diff check). Nothing in Keystone listens to or dispatches `Trackable`.
6. The README "What it provides" table lists the three, and a new "Tracking seams" section beside "Audit seams" explains opting in, with a checkout example and a pointer to refactor-circus/spotlight. CHANGELOG has an Unreleased entry. `composer test` passes, including the arch tests.

## Design

- `src/Contracts/Trackable.php`, `src/Concerns/TracksEvent.php` (new `Concerns` folder, matching the planned top-level shape of `Models\Concerns`), `src/Enums/TrackedEventName.php`.
- Pure PHP: no service provider change, no config.
- Released as the next minor version (2.2.0), so Spotlight can constrain to `^2.2`.

## Out of scope

Recording, storage or delivery (Spotlight); making any existing Keystone event `Trackable`; other packages' events.

## Risks and open questions

- Segment may add names later. The enum can grow in minor versions, and apps can always return any string from `trackAs()`.
