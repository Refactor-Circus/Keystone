<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use RefactorCircus\Keystone\Support\Surface;

function surfaceForRoute(string $name): string
{
    $request = Request::create('/');
    $request->setRouteResolver(fn (): Route => (new Route('GET', '/', fn (): null => null))->name($name));
    app()->instance('request', $request);

    return app(Surface::class)->current();
}

it('names the surface from the route', function (): void {
    expect(surfaceForRoute('acme.widgets.store'))->toBe('http');
});

it('has no built-in surface for a dashboard route', function (): void {
    expect(surfaceForRoute('atrium.dashboard'))->toBe('cli');
});

it('lets a host name its own surface', function (): void {
    app(Surface::class)->route('atrium.', 'atrium');

    expect(surfaceForRoute('atrium.dashboard'))->toBe('atrium')
        ->and(surfaceForRoute('acme.widgets.store'))->toBe('http');
});

it('lets a package name a more specific route prefix', function (): void {
    app(Surface::class)->route('acme.scim.', 'scim');

    expect(surfaceForRoute('acme.scim.users'))->toBe('scim')
        ->and(surfaceForRoute('acme.widgets.store'))->toBe('http');
});

it('picks up a prefix named after the first lookup', function (): void {
    expect(surfaceForRoute('acme.scim.users'))->toBe('http');

    app(Surface::class)->route('acme.scim.', 'scim');

    expect(surfaceForRoute('acme.scim.users'))->toBe('scim');
});

it('falls back to cli in the console', function (): void {
    expect(app(Surface::class)->current())->toBe('cli');
});

it('nests forced surfaces', function (): void {
    $surface = app(Surface::class);

    $surface->enter('cortex');

    expect($surface->using('mcp', fn (): string => $surface->current()))->toBe('mcp')
        ->and($surface->current())->toBe('cortex');

    $surface->leave();

    expect($surface->current())->toBe('cli');
});

it('names the innermost entered surface, then the outer one once the inner ends', function (): void {
    $surface = app(Surface::class);

    $seen = $surface->using('outer', function () use ($surface): array {
        $inner = $surface->using('inner', fn (): ?string => $surface->entered());

        return [$inner, $surface->entered()];
    });

    expect($seen)->toBe(['inner', 'outer']);
});

it('has no entered surface after using() returns', function (): void {
    $surface = app(Surface::class);

    $surface->using('agent', fn (): null => null);

    expect($surface->entered())->toBeNull();
});

it('has no entered surface after leave()', function (): void {
    $surface = app(Surface::class);

    $surface->enter('agent');

    expect($surface->entered())->toBe('agent');

    $surface->leave();

    expect($surface->entered())->toBeNull();
});

it('has no entered surface after a using() callback threw', function (): void {
    $surface = app(Surface::class);

    expect(fn (): mixed => $surface->using('agent', fn (): never => throw new RuntimeException('Failed.')))
        ->toThrow(RuntimeException::class, 'Failed.')
        ->and($surface->entered())->toBeNull();
});

it('has no entered surface on a new request-scoped instance', function (): void {
    $previous = app(Surface::class);
    $previous->enter('agent');

    app()->forgetScopedInstances();
    $surface = app(Surface::class);

    expect($surface)->not->toBe($previous)
        ->and($surface->entered())->toBeNull();
});

it('does not count a route or console surface as entered', function (): void {
    expect(app(Surface::class)->current())->toBe('cli')
        ->and(app(Surface::class)->entered())->toBeNull()
        ->and(surfaceForRoute('acme.widgets.store'))->toBe('http')
        ->and(app(Surface::class)->entered())->toBeNull();
});
