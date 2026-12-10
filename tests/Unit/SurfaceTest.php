<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Contracts\ScopeAuthorizable;
use Laravel\Passport\TransientToken;
use RefactorCircus\Keystone\Support\Surface;
use Workbench\App\Models\User;

function surfaceForRoute(string $name): string
{
    $request = Request::create('/');
    $request->setRouteResolver(fn (): Route => (new Route('GET', '/', fn (): null => null))->name($name));
    app()->instance('request', $request);

    return app(Surface::class)->current();
}

it('names the surface from the route', function (): void {
    expect(surfaceForRoute('acme.widgets.store'))->toBe('api');
});

it('has no built-in surface for a dashboard route', function (): void {
    expect(surfaceForRoute('atrium.dashboard'))->toBe('cli');
});

it('lets a host name its own surface', function (): void {
    app(Surface::class)->route('atrium.', 'atrium');

    expect(surfaceForRoute('atrium.dashboard'))->toBe('atrium')
        ->and(surfaceForRoute('acme.widgets.store'))->toBe('api');
});

it('lets a package name a more specific route prefix', function (): void {
    app(Surface::class)->route('acme.scim.', 'scim');

    expect(surfaceForRoute('acme.scim.users'))->toBe('scim')
        ->and(surfaceForRoute('acme.widgets.store'))->toBe('api');
});

it('picks up a prefix named after the first lookup', function (): void {
    expect(surfaceForRoute('acme.scim.users'))->toBe('api');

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
        ->and(surfaceForRoute('acme.widgets.store'))->toBe('api')
        ->and(app(Surface::class)->entered())->toBeNull();
});

/**
 * A request to `$name`, signed in through Passport with `$token` (its cookie
 * gives a TransientToken, a bearer token an AccessToken), or by no one.
 */
function surfaceForPassportRoute(string $name, ?ScopeAuthorizable $token, bool $signedIn = true): string
{
    $request = Request::create('/');
    $request->setRouteResolver(fn (): Route => (new Route('GET', '/', fn (): null => null))->name($name));
    app()->instance('request', $request);

    if ($signedIn) {
        auth()->guard()->setUser((new User)->withAccessToken($token));
    }

    return app(Surface::class)->current();
}

it('names a package API call a browser made with the Passport cookie web', function (): void {
    expect(surfaceForPassportRoute('acme.widgets.store', new TransientToken))->toBe('web');
});

it('names a package API call made with a Passport access token api', function (): void {
    expect(surfaceForPassportRoute('acme.widgets.store', new AccessToken(['oauth_access_token_id' => 'token'])))->toBe('api');
});

it('names a package API call api when the signed-in user carries no Passport token', function (): void {
    expect(surfaceForPassportRoute('acme.widgets.store', null))->toBe('api');
});

it('names a guest package API call api', function (): void {
    expect(surfaceForPassportRoute('acme.widgets.store', null, signedIn: false))->toBe('api');
});

it('keeps a surface a host or package named for a route, even from a browser', function (): void {
    app(Surface::class)->route('atrium.', 'atrium')->route('acme.scim.', 'scim');

    expect(surfaceForPassportRoute('atrium.dashboard', new TransientToken))->toBe('atrium')
        ->and(surfaceForPassportRoute('acme.scim.users', new TransientToken))->toBe('scim');
});

it('keeps an entered surface, even from a browser', function (): void {
    expect(app(Surface::class)->using('mcp', fn (): string => surfaceForPassportRoute('acme.widgets.store', new TransientToken)))->toBe('mcp');
});
