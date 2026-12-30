<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone;

use Illuminate\Support\ServiceProvider;
use RefactorCircus\Keystone\Authorization\Abilities;
use RefactorCircus\Keystone\Authorization\Contracts\Permissions;
use RefactorCircus\Keystone\Authorization\Contracts\Roles;
use RefactorCircus\Keystone\Authorization\GatePermissions;
use RefactorCircus\Keystone\Authorization\NullRoles;
use RefactorCircus\Keystone\Database\DatabaseGuard;
use RefactorCircus\Keystone\Http\Fetching\DnsHostResolver;
use RefactorCircus\Keystone\Http\Fetching\HostResolver;
use RefactorCircus\Keystone\Mail\MailerDelivery;
use RefactorCircus\Keystone\Mcp\McpHooks;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Support\Surface;

/**
 * The shared runtime every package of the suite stands on.
 *
 * It has no routes, views or config of its own: it holds the package
 * registry, the current surface and the MCP hooks other packages use to
 * extend every package's server. For authorization it holds the ability
 * registry, Gate-backed permissions and a null role store until a role store
 * binds its own with `singleton()` or `scoped()`, which wins in either
 * provider order. The database guard and the mailer delivery rule do nothing
 * until the host calls their `enforce()`.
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
        $this->app->singletonIf(DatabaseGuard::class);
        $this->app->singletonIf(MailerDelivery::class);
        $this->app->singletonIf(HostResolver::class, DnsHostResolver::class);
    }
}
