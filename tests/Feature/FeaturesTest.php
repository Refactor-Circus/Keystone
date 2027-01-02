<?php

declare(strict_types=1);

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Route;
use RefactorCircus\Keystone\Features\Features;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Support\ServiceProvider;
use RefactorCircus\Keystone\Tests\Fixtures\Bare\BareRoutesForAcmeServiceProvider;
use RefactorCircus\Keystone\Tests\Fixtures\Bare\BareServiceProvider;

function configuredPackage(bool $default = true): Package
{
    return app(PackageRegistry::class)->register(
        Package::make('plain', 'Plain')->feature('exports', config: 'exports.enabled', default: $default),
    );
}

it('reads the config switch without Pennant, whoever asks', function (mixed $value, bool $expected): void {
    config()->set('plain.exports.enabled', $value);
    $package = configuredPackage();

    expect(app(Features::class)->usesPennant())->toBeFalse()
        ->and($package->active('exports'))->toBe($expected)
        ->and($package->activeFor('exports', new User))->toBe($expected)
        ->and(app(Features::class)->registers('plain.exports'))->toBe($expected)
        ->and(app(Features::class)->middleware('plain.exports'))->toBe([]);
})->with([
    'on' => [true, true],
    'off' => [false, false],
    'env string' => ['false', false],
]);

it('falls back to the declared default when the config is silent', function (bool $default): void {
    expect(configuredPackage($default)->active('exports'))->toBe($default);
})->with([true, false]);

it('lists every declared feature with its config value', function (): void {
    configuredPackage(false);

    expect(app(Features::class)->all())->toMatchArray([
        'acme.api' => true,
        'acme.mcp' => true,
        'plain.exports' => false,
    ]);
});

it('refuses a feature no package declares', function (string $name): void {
    configuredPackage();

    app(Features::class)->active($name);
})->with(['plain.unknown', 'nobody.exports', 'plain'])->throws(InvalidArgumentException::class);

it('refuses a malformed feature name', function (string $name): void {
    Package::make('plain', 'Plain')->feature($name, config: 'x', default: true);
})->with(['', 'Exports', 'two words', 'a..b', 'a,b'])->throws(InvalidArgumentException::class);

it('keeps an api feature declared with another switch', function (): void {
    config()->set('acme.http', false);
    app(PackageRegistry::class)->get('acme')->feature('api', config: 'http', default: true);

    app()->register(BareServiceProvider::class);
    app()->register(BareRoutesForAcmeServiceProvider::class);
    app('router')->getRoutes()->refreshNameLookups();

    expect(Route::has('bare.ping'))->toBeTrue()
        ->and(Route::has('acme.history'))->toBeFalse();
});

it('leaves routes of a feature that is off unregistered without Pennant', function (bool $enabled): void {
    $package = app(PackageRegistry::class)->register(
        Package::make('plain', 'Plain')->feature('exports', config: 'exports.enabled', default: $enabled),
    );
    config()->set('plain.routes.middleware', ['api']);

    (new class(app()) extends ServiceProvider
    {
        public function load(Package $package): void
        {
            $this->loadApiRoutesFrom(fn () => Route::get('exports', fn (): string => 'ok')->name('exports'), $package, feature: 'exports');
        }
    })->load($package);
    app('router')->getRoutes()->refreshNameLookups();

    expect(Route::has('plain.exports'))->toBe($enabled)
        ->and(app(Features::class)->guard(['api'], ['plain.exports']))->toBe(['api']);
})->with([true, false]);

it('reads a strict switch as on only when it is exactly true', function (mixed $value, bool $on): void {
    $package = app(PackageRegistry::class)->register(
        Package::make('plain', 'Plain')->feature('exports', config: 'exports.enabled', default: false, strict: true),
    );

    expect($package->active('exports'))->toBeFalse();

    config()->set('plain.exports.enabled', $value);

    expect($package->active('exports'))->toBe($on);
})->with([[true, true], ['true', false], [1, false], [null, false], [false, false]]);
