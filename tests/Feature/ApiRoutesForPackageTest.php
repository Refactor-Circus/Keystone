<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Tests\Fixtures\Bare\BareRoutesForAcmeServiceProvider;
use RefactorCircus\Keystone\Tests\Fixtures\Bare\BareServiceProvider;
use RefactorCircus\Keystone\Tests\Fixtures\Closed\ClosedServiceProvider;

/**
 * Register providers after boot, as a package discovered late would be, and
 * refresh the route name lookups they add to.
 *
 * @param  class-string  ...$providers
 */
function registerRouteProviders(string ...$providers): void
{
    foreach ($providers as $provider) {
        app()->register($provider);
    }

    app('router')->getRoutes()->refreshNameLookups();
}

it('loads a route of package bare into the api group of acme', function (): void {
    config()->set('acme.routes.prefix', 'shop');
    config()->set('acme.routes.middleware', ['api', 'throttle:api']);

    registerRouteProviders(BareServiceProvider::class, BareRoutesForAcmeServiceProvider::class);

    $route = Route::getRoutes()->getByName('acme.history');

    expect($route)->not->toBeNull()
        ->and($route?->uri())->toBe('shop/history')
        ->and($route?->gatherMiddleware())->toBe(['api', 'throttle:api'])
        ->and(Route::has('bare.history'))->toBeFalse();
});

it('serves the route it loads for acme', function (): void {
    registerRouteProviders(BareServiceProvider::class, BareRoutesForAcmeServiceProvider::class);

    $acme = app(PackageRegistry::class)->get('acme');

    expect(route('acme.history', absolute: false))->toBe('/'.$acme->routePrefix().'/history')
        ->and(Route::getRoutes()->getByName('acme.history')?->gatherMiddleware())->toBe($acme->routeMiddleware());

    $this->getJson(route('acme.history'))->assertOk()->assertExactJson(['package' => 'acme']);
});

it('keeps the provider own group when no package is given', function (): void {
    config()->set('bare.routes', ['prefix' => 'bare-api', 'middleware' => ['api']]);

    registerRouteProviders(BareServiceProvider::class, BareRoutesForAcmeServiceProvider::class);

    expect(Route::getRoutes()->getByName('bare.ping')?->uri())->toBe('bare-api/ping')
        ->and(Route::getRoutes()->getByName('bare.ping')?->gatherMiddleware())->toBe(['api'])
        ->and(Route::getRoutes()->getByName('acme.history')?->uri())->toBe('acme/history');
});

it('reads the switch of the package it loads for, not its own', function (): void {
    config()->set('bare.routes.enabled', false);

    registerRouteProviders(BareServiceProvider::class, BareRoutesForAcmeServiceProvider::class);

    expect(Route::has('bare.ping'))->toBeFalse()
        ->and(Route::has('acme.history'))->toBeTrue();
});

it('loads nothing for a package whose routes are off', function (): void {
    config()->set('acme.routes.enabled', false);

    registerRouteProviders(BareServiceProvider::class, BareRoutesForAcmeServiceProvider::class);

    expect(Route::has('acme.history'))->toBeFalse()
        ->and(Route::has('bare.ping'))->toBeTrue();
});

it('loads nothing through either call form while the package routes are off', function (): void {
    config()->set('closed.routes.enabled', false);

    registerRouteProviders(ClosedServiceProvider::class);

    expect(app(PackageRegistry::class)->has('closed'))->toBeTrue()
        ->and(Route::has('closed.ping'))->toBeFalse()
        ->and(Route::has('closed.pong'))->toBeFalse();
});

it('loads both call forms once the package routes are on', function (): void {
    config()->set('closed.routes.enabled', true);

    registerRouteProviders(ClosedServiceProvider::class);

    expect(Route::getRoutes()->getByName('closed.ping')?->uri())->toBe('closed/ping')
        ->and(Route::getRoutes()->getByName('closed.pong')?->uri())->toBe('closed/pong');
});

it('loads nothing while routes are cached', function (): void {
    app()->instance('routes.cached', true);

    registerRouteProviders(BareServiceProvider::class, BareRoutesForAcmeServiceProvider::class);

    expect(app()->routesAreCached())->toBeTrue()
        ->and(Route::has('acme.history'))->toBeFalse()
        ->and(Route::has('bare.ping'))->toBeFalse();
});

it('mounts routes at the root for an empty prefix through both call forms', function (): void {
    config()->set('acme.routes.prefix', '');
    config()->set('bare.routes.prefix', '');

    registerRouteProviders(BareServiceProvider::class, BareRoutesForAcmeServiceProvider::class);

    expect(Route::getRoutes()->getByName('acme.history')?->uri())->toBe('history')
        ->and(Route::getRoutes()->getByName('bare.ping')?->uri())->toBe('ping');
});
