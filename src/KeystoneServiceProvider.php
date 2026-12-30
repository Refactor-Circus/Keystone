<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone;

use Illuminate\Support\ServiceProvider;
use RefactorCircus\Keystone\Authorization\Abilities;
use RefactorCircus\Keystone\Authorization\Contracts\Permissions;
use RefactorCircus\Keystone\Authorization\Contracts\Roles;
use RefactorCircus\Keystone\Authorization\GatePermissions;
use RefactorCircus\Keystone\Authorization\NullRoles;
use RefactorCircus\Keystone\Mcp\McpHooks;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Support\Surface;
use Saloon\Config;
use Saloon\Contracts\Sender;

/**
 * The shared runtime every package of the suite stands on.
 *
 * It has no routes, views or config of its own: it holds the package
 * registry, the current surface and the MCP hooks other packages use to
 * extend every package's server. For authorization it holds the ability
 * registry, Gate-backed permissions and a null role store until a role store
 * binds its own with `singleton()` or `scoped()`, which wins in either
 * provider order. Clients for outside services share one HTTP sender.
 */
class KeystoneServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singletonIf(PackageRegistry::class);
        $this->app->scopedIf(Surface::class);
        $this->app->singletonIf(McpHooks::class);
        $this->app->singletonIf(Abilities::class);
        $this->app->singletonIf(Permissions::class, GatePermissions::class);
        $this->app->singletonIf(Roles::class, NullRoles::class);

        // Resolved only by a connector, so Saloon stays optional. Scoped, as
        // Saloon's Laravel plugin forgets the senders it set up per request.
        $this->app->scopedIf('keystone.http.sender', fn (): Sender => Config::getDefaultSender());
    }
}
