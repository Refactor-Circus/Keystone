# Decision

- Status: approved (round 1)
- Reasons: gate green; only nits left
- Nits:
  - tests/Unit/TracksEventTest.php boots the framework (actingAs, auth()), which testing/test-layers places in Feature. Left as the spec states (Unit already uses TestCase).
- Impact: Guardian passes (1404 tests). Every other consumer failed for environmental reasons unrelated to this additive change:
  - Cortex, Foundry, Impex, Keen, PennantPlus, Polycart, Roster, Showroom: install failed because their lock files pin laravel/mcp below what refactor-circus/atrium dev-main requires (pre-existing lock drift).
  - RingMaster, Troupe: no `main` branch to create an impact worktree from.
  - Atrium: 1984/1985 pass; the one error is a spawned `artisan` subprocess missing testbench-core's autoload in the throwaway worktree.
  No consumer follow-ups are proposed.
