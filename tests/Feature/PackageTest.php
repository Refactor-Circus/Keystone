<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Registrar;
use RefactorCircus\Keystone\Auth\Authorizer;
use RefactorCircus\Keystone\Exceptions\UnknownPackageException;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Policies\Policy;
use RefactorCircus\Keystone\Tests\Fixtures\Acme\Domains\Widget\Models\WidgetModel;
use RefactorCircus\Keystone\Tests\Fixtures\Acme\Mcp\AcmeServer;
use RefactorCircus\Keystone\Tests\Fixtures\Acme\Mcp\Tools\ProbeTool;

it('registers a package from its service provider', function (): void {
    $acme = app(PackageRegistry::class)->get('acme');

    expect($acme->label)->toBe('Acme')
        ->and($acme->namespace)->toBe('RefactorCircus\Keystone\Tests\Fixtures\Acme')
        ->and($acme->server)->toBe(AcmeServer::class);
});

it('finds the package a class belongs to by the longest namespace', function (): void {
    $registry = app(PackageRegistry::class);
    $registry->register(Package::make('acme_plus', 'RefactorCircus\Keystone\Tests\Fixtures\Acme\Plus'));

    expect($registry->for(WidgetModel::class)?->key)->toBe('acme')
        ->and($registry->for('RefactorCircus\Keystone\Tests\Fixtures\Acme\Plus\Thing')?->key)->toBe('acme_plus')
        ->and($registry->for('RefactorCircus\Keystone\Tests\Fixtures\AcmeOther\Thing'))->toBeNull()
        ->and($registry->for(new WidgetModel)?->key)->toBe('acme');
});

it('remembers class lookups until another package registers', function (): void {
    $registry = app(PackageRegistry::class);
    $thing = 'RefactorCircus\Keystone\Tests\Fixtures\Acme\Plus\Thing';

    expect($registry->for($thing)?->key)->toBe('acme')
        ->and($registry->for($thing)?->key)->toBe('acme');

    $registry->register(Package::make('acme_plus', 'RefactorCircus\Keystone\Tests\Fixtures\Acme\Plus'));

    expect($registry->for($thing)?->key)->toBe('acme_plus');
});

it('refuses a class no package owns', function (): void {
    app(PackageRegistry::class)->forOrFail('App\Models\User');
})->throws(UnknownPackageException::class);

it('loads domain routes inside the package api group', function (): void {
    $this->postJson('/acme/widgets', ['name' => 'Sprocket'])
        ->assertCreated()
        ->assertJson(['package' => 'acme']);

    expect(route('acme.widgets.store', absolute: false))->toBe('/acme/widgets');
});

it('serves the package mcp server over http and locally', function (): void {
    $mcp = app(Registrar::class);

    expect($mcp->getWebServer('mcp/acme'))->not->toBeNull()
        ->and($mcp->getLocalServer('acme'))->not->toBeNull();
});

it('leaves registering a dashboard plugin to the dashboard', function (): void {
    expect(method_exists(PackageServiceProvider::class, 'registerAtriumPlugin'))->toBeFalse();
});

it('authorizes through the gate only when the package asks for it', function (): void {
    Gate::define('create', fn (): bool => false);
    Gate::policy(WidgetModel::class, DenyAllWidgetPolicy::class);

    $this->postJson('/acme/widgets', ['name' => 'Sprocket'])->assertCreated();

    config()->set('acme.authorization.enabled', true);

    // A guest is refused as unauthenticated; the route middleware let them in.
    $this->postJson('/acme/widgets', ['name' => 'Sprocket'])->assertUnauthorized();

    // A caller the request identifies another way is refused, not asked to sign in.
    $this->postJson('/acme/widgets', ['name' => 'Sprocket'], ['X-Acme-Key' => 'k'])->assertForbidden();
});

final class WidgetPartPolicy extends Policy
{
    public function view(GenericUser $user, WidgetModel $widget): bool
    {
        return $this->allowsOn($user, 'view', $widget);
    }
}

it('asks the parent policy for any signed-in user, Eloquent or not', function (): void {
    Gate::define('view', fn (?GenericUser $user, WidgetModel $widget): bool => $user?->getAuthIdentifier() === 7);
    $widget = WidgetModel::query()->create(['name' => 'Gear']);

    expect((new WidgetPartPolicy)->view(new GenericUser(['id' => 7]), $widget))->toBeTrue()
        ->and((new WidgetPartPolicy)->view(new GenericUser(['id' => 8]), $widget))->toBeFalse();
});

it('defaults authorization from the package definition', function (): void {
    $registry = app(PackageRegistry::class);
    $strict = $registry->register(Package::make('strict', 'Strict')->authorization());

    expect(Authorizer::for($strict)->enabled())->toBeTrue();

    config()->set('strict.authorization', false);

    expect(Authorizer::for($strict)->enabled())->toBeFalse();
});

final class DenyAllWidgetPolicy
{
    public function create(): bool
    {
        return false;
    }
}

it('answers a missing record on the package routes with a plain 404', function (): void {
    $this->getJson('/acme/widgets/999')
        ->assertNotFound()
        ->assertExactJson(['message' => 'Not found.']);
});

it('leaves a missing record on a page to Laravel', function (): void {
    $response = $this->get('/acme/widgets/999')->assertNotFound();

    expect($response->headers->get('Content-Type'))->not->toContain('json');
});

describe('route data', function (): void {
    it('uses a string routes.prefix, including an empty one, else the key', function (mixed $prefix, string $expected): void {
        $package = app(PackageRegistry::class)->register(Package::make('routed', 'Routed'));
        config()->set('routed.routes.prefix', $prefix);

        expect($package->routePrefix())->toBe($expected);
    })->with([
        'a path' => ['api/routed', 'api/routed'],
        'empty, for root routes' => ['', ''],
        'null' => [null, 'routed'],
        'a number' => [5, 'routed'],
        'an array' => [['api'], 'routed'],
    ]);

    it('falls back to the key when routes.prefix is absent', function (): void {
        $package = app(PackageRegistry::class)->register(Package::make('routed', 'Routed'));

        expect($package->routePrefix())->toBe('routed');
    });

    it('uses routes.middleware only when it is a list of strings', function (mixed $middleware, array $expected): void {
        $package = app(PackageRegistry::class)->register(Package::make('routed', 'Routed'));
        config()->set('routed.routes.middleware', $middleware);

        expect($package->routeMiddleware())->toBe($expected);
    })->with([
        'a list of strings' => [['api', 'throttle:api'], ['api', 'throttle:api']],
        'an empty list' => [[], []],
        'a string' => ['api', ['api', 'auth:api']],
        'an associative array' => [['first' => 'api', 'second' => 'auth:api'], ['api', 'auth:api']],
        'a mixed list' => [['api', 5], ['api', 'auth:api']],
        'null' => [null, ['api', 'auth:api']],
    ]);

    it('defaults routes.middleware to api and auth:api when absent', function (): void {
        $package = app(PackageRegistry::class)->register(Package::make('routed', 'Routed'));

        expect($package->routeMiddleware())->toBe(['api', 'auth:api']);
    });
});

final class ToollessServer extends Server {}

describe('tools', function (): void {
    it('lists the tools its server declares in TOOLS', function (): void {
        expect(app(PackageRegistry::class)->get('acme')->tools())->toBe(AcmeServer::TOOLS)
            ->and(AcmeServer::TOOLS)->toBe([ProbeTool::class]);
    });

    it('lists no tools without a server', function (): void {
        expect(Package::make('serverless', 'Serverless')->tools())->toBe([]);
    });

    it('lists no tools when its server declares no TOOLS', function (): void {
        expect(Package::make('toolless', 'Toolless')->server(ToollessServer::class)->tools())->toBe([]);
    });
});
