<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Server\Registrar;
use RefactorCircus\Keystone\Auth\Authorizer;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Tests\Fixtures\Bare\BareServiceProvider;

/**
 * @param  array<string, mixed>|null  $config
 */
function bootBare(?array $config = null): void
{
    if ($config !== null) {
        config()->set('bare', $config);
    }

    app()->register(BareServiceProvider::class);
    app('router')->getRoutes()->refreshNameLookups();
}

describe('hard defaults', function (): void {
    it('serves routes and web MCP behind auth:api, and no local MCP, when the config leaves the switches out', function (): void {
        bootBare();

        $route = Route::getRoutes()->getByName('bare.ping');

        expect($route)->not->toBeNull()
            ->and($route?->uri())->toBe('bare/ping')
            ->and($route?->gatherMiddleware())->toContain('api', 'auth:api')
            ->and(app(Registrar::class)->getWebServer('mcp/bare'))->not->toBeNull()
            ->and(app(Registrar::class)->getLocalServer('bare'))->toBeNull();
    });

    it('reads env strings as booleans', function (): void {
        bootBare([
            'routes' => ['enabled' => 'false'],
            'mcp' => ['web' => ['enabled' => '0'], 'local' => ['enabled' => 'true']],
        ]);

        expect(Route::has('bare.ping'))->toBeFalse()
            ->and(app(Registrar::class)->getWebServer('mcp/bare'))->toBeNull()
            ->and(app(Registrar::class)->getLocalServer('bare'))->not->toBeNull();
    });

    it('keeps the configured prefix, middleware, route and handle', function (): void {
        bootBare([
            'routes' => ['enabled' => true, 'prefix' => 'api/bare', 'middleware' => ['api']],
            'mcp' => ['web' => ['enabled' => true, 'route' => 'mcp/elsewhere'], 'local' => ['enabled' => true, 'handle' => 'bare-local']],
        ]);

        expect(Route::getRoutes()->getByName('bare.ping')?->uri())->toBe('api/bare/ping')
            ->and(app(Registrar::class)->getWebServer('mcp/elsewhere'))->not->toBeNull()
            ->and(app(Registrar::class)->getLocalServer('bare-local'))->not->toBeNull();
    });
});

describe('authorizes', function (): void {
    function loosePackage(): Package
    {
        return app(PackageRegistry::class)->register(Package::make('loose', 'Loose'));
    }

    it('is on when the config says nothing', function (): void {
        expect(loosePackage()->authorizes())->toBeTrue()
            ->and(Authorizer::for(loosePackage())->enabled())->toBeTrue();
    });

    it('reads authorization.enabled, cast from env strings', function (mixed $value, bool $expected): void {
        config()->set('loose.authorization', ['enabled' => $value]);

        expect(loosePackage()->authorizes())->toBe($expected)
            ->and(Authorizer::for(loosePackage())->enabled())->toBe($expected);
    })->with([
        'true' => [true, true],
        'false' => [false, false],
        'string false' => ['false', false],
        'string 0' => ['0', false],
        'string on' => ['on', true],
        'null' => [null, true],
        'unreadable' => ['maybe', true],
        'array' => [['x'], true],
    ]);

    it('reads a plain authorization bool from a config published before v2.1', function (): void {
        config()->set('loose.authorization', false);

        expect(loosePackage()->authorizes())->toBeFalse();

        config()->set('loose.authorization', true);

        expect(loosePackage()->authorizes())->toBeTrue();
    });

    it('falls back to the package definition when the config is silent', function (): void {
        $package = app(PackageRegistry::class)->register(Package::make('open', 'Open')->authorization(false));

        expect($package->authorizes())->toBeFalse();

        config()->set('open.authorization.enabled', true);

        expect($package->authorizes())->toBeTrue();
    });

    it('is what the package service provider sees', function (): void {
        bootBare(['routes' => ['middleware' => ['api']], 'authorization' => ['enabled' => false]]);

        $this->getJson('/bare/ping')->assertOk()->assertExactJson(['authorizes' => false]);

        config()->set('bare.authorization.enabled', true);

        $this->getJson('/bare/ping')->assertOk()->assertExactJson(['authorizes' => true]);
    });
});

describe('flag', function (): void {
    it('casts a switch and falls back to the default when absent', function (): void {
        $package = app(PackageRegistry::class)->register(Package::make('flags', 'Flags'));
        config()->set('flags', ['on' => 'yes', 'off' => 'off', 'odd' => 'perhaps']);

        expect($package->flag('on', false))->toBeTrue()
            ->and($package->flag('off', true))->toBeFalse()
            ->and($package->flag('odd', true))->toBeTrue()
            ->and($package->flag('missing', false))->toBeFalse()
            ->and($package->flag('missing', true))->toBeTrue();
    });
});
