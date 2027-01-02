<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone;

use Illuminate\Support\ServiceProvider;
use RefactorCircus\Keystone\Authorization\Abilities;
use RefactorCircus\Keystone\Authorization\Contracts\Permissions;
use RefactorCircus\Keystone\Authorization\Contracts\Roles;
use RefactorCircus\Keystone\Authorization\GatePermissions;
use RefactorCircus\Keystone\Authorization\NullRoles;
use RefactorCircus\Keystone\Features\Features;
use RefactorCircus\Keystone\Mcp\McpHooks;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Support\Surface;

/**
 * The shared runtime every package of the suite stands on.
 *
 * It has no routes, views or config of its own: it holds the package
 * registry, the packages' features, the current surface and the MCP hooks other packages use to
 * extend every package's server. For authorization it holds the ability
 * registry, Gate-backed permissions and a null role store until a role store
 * binds its own with `singleton()` or `scoped()`, which wins in either
 * provider order.
 */
class KeystoneServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singletonIf(PackageRegistry::class);
        $this->app->scopedIf(Surface::class);
        $this->app->singletonIf(McpHooks::class);
        $this->app->singletonIf(Features::class);
        $this->app->singletonIf(Abilities::class);
        $this->app->singletonIf(Permissions::class, GatePermissions::class);
        $this->app->singletonIf(Roles::class, NullRoles::class);
    }

    /**
     * Define the packages' Pennant flags once every provider has booted, so
     * a flag the application defines itself is kept.
     */
    public function boot(): void
    {
        $this->app->booted(fn () => $this->app->make(Features::class)->defineAll());
    }
}
