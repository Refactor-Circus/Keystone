<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Support\ServiceProvider;

it('calls back once for every package already registered, in registration order', function (): void {
    $registry = new PackageRegistry;
    $registry->register(Package::make('first', 'First'));
    $registry->register(Package::make('second', 'Second'));
    $seen = [];

    $registry->each(function (Package $package) use (&$seen): void {
        $seen[] = $package->key;
    });

    expect($seen)->toBe(['first', 'second']);
});

it('calls back once for each package registered later under a new key', function (): void {
    $registry = new PackageRegistry;
    $registry->register(Package::make('first', 'First'));
    $seen = [];

    $registry->each(function (Package $package) use (&$seen): void {
        $seen[] = $package->key;
    });

    $registry->register(Package::make('second', 'Second'));
    $registry->register(Package::make('third', 'Third'));

    expect($seen)->toBe(['first', 'second', 'third']);
});

it('runs the callbacks in the order they were added', function (): void {
    $registry = new PackageRegistry;
    $calls = [];

    $registry->each(function (Package $package) use (&$calls): void {
        $calls[] = 'one:'.$package->key;
    });
    $registry->each(function (Package $package) use (&$calls): void {
        $calls[] = 'two:'.$package->key;
    });

    $registry->register(Package::make('first', 'First'));
    $registry->register(Package::make('second', 'Second'));

    expect($calls)->toBe(['one:first', 'two:first', 'one:second', 'two:second']);
});

it('finds the new package by class from inside a callback', function (): void {
    $registry = new PackageRegistry;
    $registry->register(Package::make('first', 'First'));
    expect($registry->for('Second\Thing'))->toBeNull();

    $owners = [];
    $registry->each(function (Package $package) use ($registry, &$owners): void {
        $owners[$package->key] = $registry->for($package->namespace.'\Thing')?->key;
    });

    $registry->register(Package::make('second', 'Second'));

    expect($owners)->toBe(['first' => 'first', 'second' => 'second']);
});

it('reaches every callback with a package a callback registers from inside each()', function (): void {
    $registry = new PackageRegistry;
    $registry->register(Package::make('first', 'First'));
    $before = [];
    $after = [];

    $registry->each(function (Package $package) use (&$before): void {
        $before[] = $package->key;
    });

    $registry->each(function (Package $package) use ($registry, &$after): void {
        $after[] = $package->key;

        if ($package->key === 'first') {
            $registry->register(Package::make('spawned', 'Spawned'));
        }
    });

    expect($before)->toBe(['first', 'spawned'])
        ->and($after)->toBe(['first', 'spawned'])
        ->and($registry->has('spawned'))->toBeTrue();
});

it('replaces a package registered again under its key without calling back again', function (): void {
    $registry = new PackageRegistry;
    $registry->register(Package::make('first', 'First'));
    $seen = [];

    $registry->each(function (Package $package) use (&$seen): void {
        $seen[] = $package->key;
    });

    $replacement = $registry->register(Package::make('first', 'First\Replaced'));

    expect($seen)->toBe(['first'])
        ->and($registry->get('first'))->toBe($replacement)
        ->and($registry->get('first')->namespace)->toBe('First\Replaced');
});

/**
 * A provider that loads a route into the api group of any package it is given.
 */
function routesForEveryPackage(): ServiceProvider
{
    return new class(app()) extends ServiceProvider
    {
        public function loadPing(Package $package): void
        {
            $this->loadApiRoutesFrom(function (): void {
                Route::get('ping', fn (): string => 'pong')->name('ping');
            }, $package);
        }
    };
}

it('does not route a package registered after the routes were loaded', function (): void {
    $registry = app(PackageRegistry::class);
    $provider = routesForEveryPackage();

    foreach ($registry->all() as $package) {
        $provider->loadPing($package);
    }

    $registry->register(Package::make('late', 'Late'));
    app('router')->getRoutes()->refreshNameLookups();

    expect(Route::has('acme.ping'))->toBeTrue()
        ->and(Route::has('late.ping'))->toBeFalse();
});

it('does not route a package registered while routes are cached', function (): void {
    app()->instance('routes.cached', true);
    $registry = app(PackageRegistry::class);
    $provider = routesForEveryPackage();

    $registry->each(function (Package $package) use ($registry, $provider): void {
        $provider->loadPing($registry->get($package->key));
    });

    $registry->register(Package::make('late', 'Late'));
    app('router')->getRoutes()->refreshNameLookups();

    expect(Route::has('acme.ping'))->toBeFalse()
        ->and(Route::has('late.ping'))->toBeFalse();
});
