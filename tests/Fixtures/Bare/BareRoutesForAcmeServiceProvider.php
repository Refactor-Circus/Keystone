<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Tests\Fixtures\Bare;

use Illuminate\Support\Facades\Route;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * A provider of package `bare` that adds a route to another package, `acme`:
 * the route lands in acme's API group, with acme's prefix, middleware and
 * name prefix, as an extension adding a route to every package would.
 */
final class BareRoutesForAcmeServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $acme = $this->app->make(PackageRegistry::class)->get('acme');

        $this->loadApiRoutesFrom(function () use ($acme): void {
            Route::get('history', fn (): array => ['package' => $acme->key])->name('history');
        }, $acme);
    }
}
