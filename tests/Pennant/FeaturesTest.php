<?php

declare(strict_types=1);

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Server\Registrar;
use Laravel\Pennant\Feature;
use RefactorCircus\Keystone\Features\Features;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Support\ServiceProvider;
use RefactorCircus\Keystone\Tests\Fixtures\Bare\BareServiceProvider;
use RefactorCircus\Keystone\Tests\Fixtures\Unflagged\UnflaggedServiceProvider;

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

it('ignores a user\'s own value for a feature that is for everyone', function (): void {
    $package = app(PackageRegistry::class)->register(
        Package::make('flagged', 'Flagged')->feature('exports', config: 'exports.enabled', default: false, everyone: true),
    );
    app(Features::class)->defineAll();

    Feature::for(flagUser(1))->activate('flagged.exports');

    expect($package->activeFor('exports', flagUser(1)))->toBeFalse();

    Feature::for(null)->activate('flagged.exports');

    expect($package->activeFor('exports', flagUser(1)))->toBeTrue();
});

it('checks a feature for everyone before the other middleware, and one per user after it', function (): void {
    app(PackageRegistry::class)->register(Package::make('flagged', 'Flagged')
        ->feature('api', config: 'routes.enabled', default: true, everyone: true)
        ->feature('exports', config: 'exports.enabled', default: true));

    $features = app(Features::class);

    expect($features->guard(['api', 'auth:api'], ['flagged.exports', 'flagged.api']))->toBe([
        ...$features->middleware('flagged.api'),
        'api',
        'auth:api',
        ...$features->middleware('flagged.exports'),
    ]);
});

it('runs none of a closed public route\'s middleware', function (): void {
    $ran = false;
    $package = app(PackageRegistry::class)->register(
        Package::make('flagged', 'Flagged')->feature('api', config: 'routes.enabled', default: false, everyone: true),
    );

    Route::aliasMiddleware('work', function (mixed $request, Closure $next) use (&$ran): mixed {
        $ran = true;

        return $next($request);
    });
    Route::get('flagged', fn (): string => 'ok')->middleware(app(Features::class)->guard(['work'], ['flagged.api']));

    $this->getJson('/flagged')->assertNotFound();
    expect($ran)->toBeFalse();

    Feature::for(null)->activate('flagged.api');

    $this->getJson('/flagged')->assertOk();
    expect($ran)->toBeTrue()->and($package->active('api'))->toBeTrue();
});

it('puts routes behind a feature of the package as well as its api', function (): void {
    $package = app(PackageRegistry::class)->register(
        Package::make('flagged', 'Flagged')
            ->feature('api', config: 'routes.enabled', default: true)
            ->feature('exports', config: 'exports.enabled', default: true),
    );
    config()->set('flagged.routes.middleware', ['api']);

    (new class(app()) extends ServiceProvider
    {
        public function load(Package $package): void
        {
            $this->loadFeatureRoutesFrom('exports', fn () => Route::get('exports', fn (): string => 'ok'), $package);
        }
    })->load($package);

    $this->getJson('/flagged/exports')->assertOk();

    Feature::for(null)->deactivate('flagged.exports');
    $this->getJson('/flagged/exports')->assertNotFound();

    Feature::for(null)->activate('flagged.exports');
    Feature::for(null)->deactivate('flagged.api');
    $this->getJson('/flagged/exports')->assertNotFound();
});

it('defines no flag for a package that declares none, and leaves its config in charge', function (bool $enabled): void {
    config()->set('unflagged', [
        'routes' => ['enabled' => $enabled, 'middleware' => ['api']],
        'mcp' => ['web' => ['enabled' => $enabled, 'middleware' => ['api']]],
    ]);

    app()->register(UnflaggedServiceProvider::class);
    app(Features::class)->defineAll();
    app('router')->getRoutes()->refreshNameLookups();

    expect(app(PackageRegistry::class)->get('unflagged')->declares('api'))->toBeFalse()
        ->and(array_filter(Feature::defined(), fn (string $flag): bool => str_starts_with($flag, 'unflagged')))->toBe([])
        ->and(Route::has('unflagged.ping'))->toBe($enabled)
        ->and(app(Registrar::class)->getWebServer('mcp/unflagged') !== null)->toBe($enabled);

    if ($enabled) {
        expect(Route::getRoutes()->getByName('unflagged.ping')?->gatherMiddleware())->toBe(['api']);
    }
})->with([true, false]);
