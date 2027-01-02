<?php

declare(strict_types=1);

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Server\Registrar;
use Laravel\Pennant\Feature;
use RefactorCircus\Keystone\Features\Features;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Tests\Fixtures\Bare\BareServiceProvider;

function flaggedPackage(): Package
{
    return app(PackageRegistry::class)->register(
        Package::make('flagged', 'Flagged')->feature('exports', config: 'exports.enabled', default: true),
    );
}

function flagUser(int $id): User
{
    return (new User)->forceFill(['id' => $id]);
}

function bootFlaggedBare(): void
{
    config()->set('bare.routes', ['enabled' => true, 'middleware' => ['api']]);

    app()->register(BareServiceProvider::class);
    app(Features::class)->defineAll();
    app('router')->getRoutes()->refreshNameLookups();
}

it('defines a flag for every feature once the application has booted', function (): void {
    expect(Feature::defined())->toContain('acme.api', 'acme.mcp');
});

it('starts a flag at the config value, for everyone and for a user', function (bool $configured): void {
    config()->set('flagged.exports.enabled', $configured);

    expect(flaggedPackage()->active('exports'))->toBe($configured)
        ->and(flaggedPackage()->activeFor('exports', flagUser(1)))->toBe($configured);
})->with([true, false]);

it('lets the flag win over the config', function (): void {
    config()->set('flagged.exports.enabled', false);
    $package = flaggedPackage();
    app(Features::class)->defineAll();

    Feature::for(null)->activate('flagged.exports');

    expect($package->active('exports'))->toBeTrue()
        ->and($package->activeFor('exports', flagUser(1)))->toBeTrue();
});

it('gives one user a value of their own', function (): void {
    config()->set('flagged.exports.enabled', false);
    $package = flaggedPackage();
    app(Features::class)->defineAll();

    Feature::for(flagUser(1))->activate('flagged.exports');

    expect($package->activeFor('exports', flagUser(1)))->toBeTrue()
        ->and($package->activeFor('exports', flagUser(2)))->toBeFalse()
        ->and($package->active('exports'))->toBeFalse();

    $this->actingAs(flagUser(1));

    expect($package->active('exports'))->toBeTrue();
});

it('asks the value for everyone for a user Pennant cannot hold a value for', function (): void {
    expect(flaggedPackage()->activeFor('exports', new stdClass))->toBeTrue();
});

it('keeps a flag the application defined itself', function (): void {
    Feature::define('flagged.exports', fn (mixed $scope): bool => false);
    $package = flaggedPackage();
    app(Features::class)->defineAll();

    expect($package->active('exports'))->toBeFalse();
});

it('answers 404 on the api while its flag is off, and again once it is on', function (): void {
    bootFlaggedBare();
    $this->getJson('/bare/ping')->assertOk();

    Feature::for(null)->deactivate('bare.api');
    $this->getJson('/bare/ping')->assertNotFound()->assertJsonPath('message', 'Not found.');

    Feature::for(null)->activate('bare.api');
    $this->getJson('/bare/ping')->assertOk();
});

it('answers the api for the one user whose flag is on', function (): void {
    bootFlaggedBare();
    Feature::for(null)->deactivate('bare.api');
    Feature::for(flagUser(1))->activate('bare.api');

    $this->getJson('/bare/ping')->assertNotFound();
    $this->actingAs(flagUser(2))->getJson('/bare/ping')->assertNotFound();
    $this->actingAs(flagUser(1))->getJson('/bare/ping')->assertOk();
});

it('registers a route and the mcp server whose config is off, and keeps them closed', function (): void {
    config()->set('bare', [
        'routes' => ['enabled' => false, 'middleware' => ['api']],
        'mcp' => ['web' => ['enabled' => false, 'middleware' => []]],
    ]);

    app()->register(BareServiceProvider::class);
    app('router')->getRoutes()->refreshNameLookups();

    expect(Route::has('bare.ping'))->toBeTrue()
        ->and(app(Registrar::class)->getWebServer('mcp/bare'))->not->toBeNull();

    $ping = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'];

    $this->getJson('/bare/ping')->assertNotFound();
    $this->postJson('/mcp/bare', $ping)->assertNotFound();

    Feature::for(null)->activate(['bare.api', 'bare.mcp']);

    $this->getJson('/bare/ping')->assertOk();
    $this->postJson('/mcp/bare', $ping)->assertOk();
});

it('checks the flag after the middleware that signs the user in', function (): void {
    config()->set('bare.routes', ['enabled' => true, 'middleware' => ['api', 'auth:api']]);

    app()->register(BareServiceProvider::class);
    app('router')->getRoutes()->refreshNameLookups();

    $middleware = Route::getRoutes()->getByName('bare.ping')?->gatherMiddleware() ?? [];

    expect($middleware)->toBe(['api', 'auth:api', ...app(Features::class)->middleware('bare.api')]);
});
