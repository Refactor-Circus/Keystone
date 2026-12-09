<?php

declare(strict_types=1);

use Illuminate\Container\Container;
use RefactorCircus\Keystone\Authorization\Abilities;
use RefactorCircus\Keystone\Authorization\Contracts\Permissions;
use RefactorCircus\Keystone\Authorization\Contracts\Roles;
use RefactorCircus\Keystone\Authorization\GatePermissions;
use RefactorCircus\Keystone\Authorization\NullRoles;
use RefactorCircus\Keystone\KeystoneServiceProvider;
use RefactorCircus\Keystone\Mcp\McpHooks;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Support\Surface;
use RefactorCircus\Keystone\Testing\FakePermissions;
use RefactorCircus\Keystone\Testing\FakeRoles;

it('binds every shared service after boot', function (string $abstract): void {
    expect(app()->bound($abstract))->toBeTrue();
})->with([
    'package registry' => [PackageRegistry::class],
    'surface' => [Surface::class],
    'mcp hooks' => [McpHooks::class],
    'abilities' => [Abilities::class],
    'permissions' => [Permissions::class],
    'roles' => [Roles::class],
]);

it('binds the authorization defaults', function (): void {
    expect(app(Permissions::class))->toBeInstanceOf(GatePermissions::class)
        ->and(app(Roles::class))->toBeInstanceOf(NullRoles::class);
});

it('shares the mcp hooks and the registry for the process, the surface per scope', function (): void {
    $hooks = app(McpHooks::class);
    $registry = app(PackageRegistry::class);
    $surface = app(Surface::class);

    expect(app(McpHooks::class))->toBe($hooks)
        ->and(app(Surface::class))->toBe($surface);

    app()->forgetScopedInstances();

    expect(app(McpHooks::class))->toBe($hooks)
        ->and(app(PackageRegistry::class))->toBe($registry)
        ->and(app(Surface::class))->not->toBe($surface);
});

it('keeps a binding made before it registers', function (string $abstract, Closure $stub): void {
    $container = new Container;
    $instance = $stub();
    $container->singleton($abstract, fn (): object => $instance);

    (new KeystoneServiceProvider($container))->register();

    expect($container->make($abstract))->toBe($instance);
})->with([
    'package registry' => [PackageRegistry::class, fn (): PackageRegistry => new PackageRegistry],
    'surface' => [Surface::class, fn (): Surface => new Surface(app(), app(PackageRegistry::class))],
    'mcp hooks' => [McpHooks::class, fn (): McpHooks => new McpHooks],
    'abilities' => [Abilities::class, fn (): Abilities => new Abilities],
    'permissions' => [Permissions::class, fn (): Permissions => new FakePermissions],
    'roles' => [Roles::class, fn (): Roles => new FakeRoles],
]);

it('binds nothing for the audit seams it no longer ships', function (string $abstract): void {
    expect(app()->bound($abstract))->toBeFalse();
})->with([
    'audit hooks' => ['RefactorCircus\Keystone\Audit\AuditHooks'],
    'audit trail' => ['RefactorCircus\Keystone\Audit\Contracts\AuditTrail'],
]);
