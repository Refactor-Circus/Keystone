<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Support;

use Closure;
use Illuminate\Contracts\Foundation\CachesRoutes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider as BaseServiceProvider;
use RefactorCircus\Keystone\Features\Features;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;

/**
 * Base class for a package's domain service providers.
 *
 * The provider finds its package by namespace, so `loadApiRoutesFrom()` can
 * put every JSON API route in one group - the package's configured
 * `routes.prefix` and `routes.middleware`, and its `{key}.` name prefix -
 * without each domain building the group itself.
 */
abstract class ServiceProvider extends BaseServiceProvider
{
    /**
     * The package this provider belongs to.
     */
    protected function package(): Package
    {
        return $this->app->make(PackageRegistry::class)->forOrFail(static::class);
    }

    /**
     * Load a routes file, or a closure declaring routes, inside a package's
     * JSON API route group: this provider's own package, or the one given,
     * so a provider can add a route to another package (or, through
     * `PackageRegistry::each()`, to every package). The routes are
     * behind that package's `api` feature when it declares one: with Pennant
     * they always load and answer 404 while the flag is off. A package that
     * declares none has no flag, and nothing loads while its `routes.enabled`
     * config key is off (it is on when absent). Nothing loads while routes
     * are cached. The group takes the package's `routePrefix()`,
     * `routeMiddleware()` and its `{key}.` name prefix.
     *
     * Routes load once, when this is called: a package registered after
     * routes are loaded or cached gets none from that call.
     */
    protected function loadApiRoutesFrom(string|Closure $routes, ?Package $package = null): void
    {
        $this->loadRoutesBehind([], $routes, $package ?? $this->package());
    }

    /**
     * `loadApiRoutesFrom()` for routes that are behind another feature the
     * package declared, such as `transfers`, as well as its `api`.
     */
    protected function loadFeatureRoutesFrom(string $feature, string|Closure $routes, ?Package $package = null): void
    {
        $package ??= $this->package();

        $this->loadRoutesBehind([$package->key.'.'.$feature], $routes, $package);
    }

    /**
     * @param  list<string>  $names  full names, besides the package's `api`, if it has one
     */
    private function loadRoutesBehind(array $names, string|Closure $routes, Package $package): void
    {
        $features = $this->app->make(Features::class);

        if ($package->declares('api')) {
            $names = [$package->key.'.api', ...$names];
        } elseif (! $package->flag('routes.enabled', true)) {
            return;
        }

        if (! array_all($names, $features->registers(...)) || $this->routesAreCached()) {
            return;
        }

        Route::prefix($package->routePrefix())
            ->middleware($features->guard($package->routeMiddleware(), $names))
            ->name($package->key.'.')
            ->group($routes);
    }

    /**
     * Keep the names models were stored under before they moved into their
     * domain, so any polymorphic `*_type` column or other record written with
     * the old names still resolves - and new records keep writing the same
     * value. The first alias listed for a model is the one it writes.
     *
     * @param  array<string, class-string<Model>>  $map
     */
    protected function keepMorphAliases(array $map): void
    {
        Relation::morphMap($map);
    }

    protected function routesAreCached(): bool
    {
        return $this->app instanceof CachesRoutes && $this->app->routesAreCached();
    }
}
